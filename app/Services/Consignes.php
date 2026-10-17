<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Client;
use App\Models\Emballage;
use App\Models\JournalActivite;
use App\Models\MouvementEmballage;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Emballages consignés (casiers, bouteilles, bouteilles de gaz…).
 *
 * Règles :
 * - un produit peut être lié à un type d'emballage : chaque unité vendue part dans un emballage à régler sur la vente ;
 * - à la vente, pour chaque emballage : le client rapporte autant de vides (échange, rien ne bouge),
 *   ou paie la consigne (l'argent entre dans la caisse, ce n'est pas du chiffre d'affaires),
 *   ou l'emporte en prêt (client enregistré seulement : il le doit à la boutique) ;
 * - au retour des vides, les emballages prêtés sont repris d'abord (rien à rendre), puis les consignés : la consigne est rendue ;
 * - un client de passage qui rapporte un vide récupère la consigne en cours ;
 * - emballage gardé ou cassé : le client paie la consigne des emballages prêtés, la consigne déjà versée est gardée ;
 * - vente annulée : ses emballages reviennent et la consigne payée est rendue.
 */
class Consignes
{
    public function __construct(private CaisseService $caisse)
    {
    }

    /**
     * Emballages à régler sur une vente : vendus (unités de base, hors articles retournés), déjà réglés, reste.
     *
     * @return Collection<int, array{emballage:Emballage, vendus:int, regles:int, reste:int}>
     */
    public function aRegler(Vente $vente): Collection
    {
        $vente->loadMissing('lignes.produit.emballage');
        $vendus = [];
        $emballages = [];
        foreach ($vente->lignes as $l) {
            $e = $l->produit?->emballage;
            if (! $e) {
                continue;
            }
            $emballages[$e->id] = $e;
            $vendus[$e->id] = ($vendus[$e->id] ?? 0) + (int) round(($l->quantite - $l->quantite_retournee) * ($l->facteur ?: 1));
        }
        if (! $emballages) {
            return collect();
        }
        $regles = MouvementEmballage::where('vente_id', $vente->id)->whereIn('type', ['sortie', 'echange'])
            ->selectRaw('emballage_id, SUM(quantite) as q')->groupBy('emballage_id')->pluck('q', 'emballage_id');

        return collect($emballages)->map(fn (Emballage $e) => [
            'emballage' => $e, 'vendus' => $vendus[$e->id], 'regles' => (int) ($regles[$e->id] ?? 0),
            'reste' => max(0, $vendus[$e->id] - (int) ($regles[$e->id] ?? 0)),
        ])->values();
    }

    /** Nombre d'emballages restant à régler sur la vente (toutes sortes confondues). */
    public function resteARegler(Vente $vente): int
    {
        return $vente->statut === 'validee' ? (int) $this->aRegler($vente)->sum('reste') : 0;
    }

    /** @param  string  $choix  echange | consigne | pret */
    public function reglerVente(Vente $vente, Emballage $e, int $quantite, string $choix, ?string $mode, User $auteur): MouvementEmballage
    {
        return DB::transaction(function () use ($vente, $e, $quantite, $choix, $mode, $auteur) {
            $v = Vente::whereKey($vente->id)->lockForUpdate()->firstOrFail();
            if ($v->statut !== 'validee') {
                throw new OperationRefusee('Cette vente est annulée : plus rien à régler.');
            }
            $ligne = $this->aRegler($v)->firstWhere('emballage.id', $e->id);
            if (! $ligne || $ligne['reste'] <= 0) {
                throw new OperationRefusee("Les {$e->nom} de cette vente sont déjà réglés.");
            }
            if ($quantite < 1 || $quantite > $ligne['reste']) {
                throw new OperationRefusee("Il reste {$ligne['reste']} {$e->nom} à régler sur cette vente.");
            }
            $client = $v->client;
            $d = match ($choix) {
                'echange' => ['type' => 'echange', 'quantite' => $quantite],
                'consigne' => ['type' => 'sortie', 'quantite' => $quantite, 'consignes' => $quantite,
                    'depot' => $quantite * $e->consigne, 'montant' => $quantite * $e->consigne, 'mode' => $mode ?: 'especes'],
                'pret' => $client ? ['type' => 'sortie', 'quantite' => $quantite]
                    : throw new OperationRefusee('Un prêt d\'emballage se fait à un client enregistré : pour un client de passage, encaissez la consigne.'),
                default => throw new OperationRefusee('Choisissez comment le client règle ses emballages.'),
            };
            if (($d['montant'] ?? 0) > 0) {
                $this->caisse->verifierOuverte($auteur);
            }
            $m = $this->mouvement($e, $client, $v, $d, $auteur);
            JournalActivite::noter('consigne', "Vente {$v->numero} : {$quantite} {$e->nom} — ".mb_strtolower($m->libelle())
                .($m->montant ? ' ('.gnf($m->montant).', '.libelle_mode($m->mode).')' : '').($client ? ' — '.$client->nomComplet() : ''));

            return $m;
        });
    }

    /**
     * Vides rapportés : les emballages prêtés sont repris d'abord, puis les consignés (consigne rendue).
     * Sans client : la consigne en cours est rendue au porteur.
     */
    public function retour(Emballage $e, int $quantite, ?Client $client, ?string $mode, User $auteur, ?string $note = null): MouvementEmballage
    {
        if ($quantite < 1) {
            throw new OperationRefusee('Indiquez le nombre d\'emballages rapportés.');
        }

        return DB::transaction(function () use ($e, $quantite, $client, $mode, $auteur, $note) {
            if ($client) {
                Client::whereKey($client->id)->lockForUpdate()->first();
                $s = $this->solde($client, $e);
                if ($quantite > $s['chez_client']) {
                    throw new OperationRefusee($s['chez_client'] > 0
                        ? "{$client->nomComplet()} n'a que {$s['chez_client']} {$e->nom} à rendre."
                        : "{$client->nomComplet()} n'a aucun {$e->nom} à rendre : enregistrez le retour sans client pour rendre la consigne au porteur.");
                }
                $consignes = max(0, $quantite - $s['pretes']);
                $rendu = $consignes === 0 ? 0 : ($consignes >= $s['consignes'] ? $s['depot'] : intdiv($s['depot'] * $consignes, max(1, $s['consignes'])));
            } else {
                $consignes = $quantite;
                $rendu = $quantite * $e->consigne;
            }
            if ($rendu > 0) {
                $this->caisse->verifierOuverte($auteur);
            }
            $m = $this->mouvement($e, $client, null, ['type' => 'retour', 'quantite' => -$quantite, 'consignes' => -$consignes,
                'depot' => -$rendu, 'montant' => -$rendu, 'mode' => $rendu ? ($mode ?: 'especes') : null, 'note' => $note], $auteur);
            JournalActivite::noter('consigne', "{$quantite} {$e->nom} rapporté(s)".($client ? ' par '.$client->nomComplet() : ' (client de passage)')
                .($rendu ? ' — consigne rendue : '.gnf($rendu).' ('.libelle_mode($m->mode).')' : ' — rien à rendre (emballages prêtés)'));

            return $m;
        });
    }

    /** Emballages gardés ou cassés par le client : les prêtés sont payés maintenant, la consigne des autres est gardée. */
    public function garde(Emballage $e, int $quantite, Client $client, ?string $mode, User $auteur, ?string $note = null): MouvementEmballage
    {
        if ($quantite < 1) {
            throw new OperationRefusee('Indiquez le nombre d\'emballages gardés ou cassés.');
        }

        return DB::transaction(function () use ($e, $quantite, $client, $mode, $auteur, $note) {
            Client::whereKey($client->id)->lockForUpdate()->first();
            $s = $this->solde($client, $e);
            if ($quantite > $s['chez_client']) {
                throw new OperationRefusee("{$client->nomComplet()} n'a que {$s['chez_client']} {$e->nom} chez lui.");
            }
            $pretes = min($quantite, $s['pretes']);
            $consignes = $quantite - $pretes;
            $garde = $consignes === 0 ? 0 : ($consignes >= $s['consignes'] ? $s['depot'] : intdiv($s['depot'] * $consignes, max(1, $s['consignes'])));
            $paye = $pretes * $e->consigne;
            if ($paye > 0) {
                $this->caisse->verifierOuverte($auteur);
            }
            $m = $this->mouvement($e, $client, null, ['type' => 'garde', 'quantite' => -$quantite, 'consignes' => -$consignes,
                'depot' => -$garde, 'montant' => $paye, 'mode' => $paye ? ($mode ?: 'especes') : null, 'note' => $note], $auteur);
            JournalActivite::noter('consigne', "{$quantite} {$e->nom} gardé(s) ou cassé(s) par {$client->nomComplet()}"
                .($paye ? ' — payé : '.gnf($paye).' ('.libelle_mode($m->mode).')' : '').($garde ? ' — consigne gardée : '.gnf($garde) : ''));

            return $m;
        });
    }

    /** Vente annulée : ses emballages reviennent, la consigne payée est rendue au même moyen de paiement. */
    public function annulerVente(Vente $vente): void
    {
        $mouvements = MouvementEmballage::where('vente_id', $vente->id)->where('type', 'sortie')->get();
        if ($mouvements->isEmpty()) {
            return;
        }
        if ($mouvements->sum('montant') > 0) {
            $this->caisse->verifierOuverte(auth()->user());
        }
        foreach ($mouvements->groupBy(fn ($m) => $m->emballage_id.'|'.$m->mode) as $groupe) {
            $premier = $groupe->first();
            MouvementEmballage::create(['emballage_id' => $premier->emballage_id, 'client_id' => $premier->client_id, 'vente_id' => $vente->id,
                'user_id' => auth()->id(), 'type' => 'annulation', 'quantite' => -$groupe->sum('quantite'), 'consignes' => -$groupe->sum('consignes'),
                'depot' => -$groupe->sum('depot'), 'montant' => -$groupe->sum('montant'), 'mode' => $premier->mode, 'date_mouvement' => now()]);
        }
    }

    /** @return array{chez_client:int, consignes:int, pretes:int, depot:int} */
    public function solde(Client $client, Emballage $e): array
    {
        $r = MouvementEmballage::where('client_id', $client->id)->where('emballage_id', $e->id)->where('type', '!=', 'echange')
            ->selectRaw('COALESCE(SUM(quantite), 0) as q, COALESCE(SUM(consignes), 0) as c, COALESCE(SUM(depot), 0) as d')->first();
        $q = max(0, (int) $r->q);
        $c = min($q, max(0, (int) $r->c));

        return ['chez_client' => $q, 'consignes' => $c, 'pretes' => $q - $c, 'depot' => max(0, (int) $r->d)];
    }

    /**
     * Emballages encore chez les clients (un client enregistré par ligne et par emballage).
     *
     * @return Collection<int, object{client_id:int, emballage_id:int, chez_client:int, consignes:int, pretes:int, depot:int}>
     */
    public function chezLesClients(?Client $client = null): Collection
    {
        return MouvementEmballage::whereNotNull('client_id')->where('type', '!=', 'echange')
            ->when($client, fn ($q) => $q->where('client_id', $client->id))
            ->selectRaw('client_id, emballage_id, SUM(quantite) as q, SUM(consignes) as c, SUM(depot) as d')
            ->groupBy('client_id', 'emballage_id')->havingRaw('SUM(quantite) > 0')->get()
            ->map(function ($r) {
                $q = (int) $r->q;
                $c = min($q, max(0, (int) $r->c));

                return (object) ['client_id' => (int) $r->client_id, 'emballage_id' => (int) $r->emballage_id,
                    'chez_client' => $q, 'consignes' => $c, 'pretes' => $q - $c, 'depot' => max(0, (int) $r->d)];
            });
    }

    /** Consigne détenue par la boutique (à rendre quand les vides reviendront), clients de passage compris. */
    public function consigneDetenue(): int
    {
        return max(0, (int) MouvementEmballage::sum('depot'));
    }

    private function mouvement(Emballage $e, ?Client $client, ?Vente $vente, array $d, User $auteur): MouvementEmballage
    {
        return MouvementEmballage::create($d + ['emballage_id' => $e->id, 'client_id' => $client?->id, 'vente_id' => $vente?->id,
            'user_id' => $auteur->id, 'date_mouvement' => now()]);
    }
}
