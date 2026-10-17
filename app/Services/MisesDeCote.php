<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Devis;
use App\Models\JournalActivite;
use App\Models\LigneDevis;
use App\Models\Produit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Mise de côté (réservation avec acomptes) : la marchandise d'un devis est réservée jusqu'à sa date limite.
 * Quantités en unités de base (2 cartons de 12 = 24). Après la date limite, la réservation tombe d'elle-même.
 */
class MisesDeCote
{
    public const JOURS_MAX = 90;

    /** Devis dont la marchandise est actuellement réservée */
    public static function actives()
    {
        return Devis::where('statut', 'en_cours')->whereNotNull('mis_de_cote_le')
            ->whereDate('valable_jusqu_au', '>=', today()->toDateString());
    }

    /** Quantités réservées par produit : [produit_id => quantité], sauf pour le devis $sauf (celui qu'on transforme en vente). */
    public function reserves(array $produitIds = [], ?int $sauf = null): array
    {
        return LigneDevis::whereIn('devis_id', self::actives()->when($sauf, fn ($q) => $q->whereKeyNot($sauf))->select('id'))
            ->whereNotNull('produit_id')->when($produitIds, fn ($q) => $q->whereIn('produit_id', $produitIds))
            ->selectRaw('produit_id, SUM(quantite * COALESCE(NULLIF(facteur, 0), 1)) as q')->groupBy('produit_id')
            ->pluck('q', 'produit_id')->map(fn ($q) => round((float) $q, 2))->all();
    }

    public function reserve(int $produitId, ?int $sauf = null): float
    {
        return $this->reserves([$produitId], $sauf)[$produitId] ?? 0.0;
    }

    /**
     * Refuse une sortie de stock qui prendrait de la marchandise mise de côté pour un autre client.
     * $quantite en unités de base ; $sauf : devis dont la marchandise sort (sa propre réservation est libre).
     */
    public function verifierDisponible(Produit $p, float $quantite, ?int $sauf = null): void
    {
        $reserve = $this->reserve($p->id, $sauf);
        if ($reserve <= 0 || config('gestion.stock_negatif_autorise')) {
            return;
        }
        $stock = (float) Produit::whereKey($p->id)->value('stock');
        $libre = max(0, round($stock - $reserve, 2));
        if ($quantite > $libre) {
            $pour = self::actives()->when($sauf, fn ($q) => $q->whereKeyNot($sauf))
                ->whereHas('lignes', fn ($q) => $q->where('produit_id', $p->id))->orderBy('valable_jusqu_au')->limit(3)->get();
            throw new OperationRefusee(sprintf('« %s » : %s en stock, dont %s mis de côté pour des clients (%s). Vous pouvez en vendre %s.',
                $p->designation, qte($stock), qte($reserve),
                $pour->map(fn (Devis $d) => $d->numero.' — '.$d->nomClient().', jusqu\'au '.$d->valable_jusqu_au->format('d/m'))->implode(' ; '),
                qte($libre)));
        }
    }

    /** Met la marchandise du devis de côté jusqu'au $jusquau (date limite de retrait, prix garantis jusque-là). */
    public function mettreDeCote(Devis $devis, Carbon $jusquau, User $auteur): Devis
    {
        return DB::transaction(function () use ($devis, $jusquau, $auteur) {
            $d = Devis::whereKey($devis->id)->lockForUpdate()->with('lignes.produit')->firstOrFail();
            if ($d->statut !== 'en_cours' || $d->estExpire()) {
                throw new OperationRefusee('Seul un devis en cours (non expiré) peut être mis de côté.');
            }
            if ($d->acompte <= 0) {
                throw new OperationRefusee('Encaissez d\'abord un acompte : il engage le client avant de lui réserver la marchandise.');
            }
            if ($d->client_id === null && blank($d->client_nom)) {
                throw new OperationRefusee('Indiquez le client du devis : la marchandise lui est réservée.');
            }
            if ($jusquau->lt(today()) || $jusquau->gt(today()->addDays(self::JOURS_MAX))) {
                throw new OperationRefusee('La date limite de retrait doit être entre aujourd\'hui et dans '.self::JOURS_MAX.' jours.');
            }
            // On ne réserve que ce qui est là : stock moins ce qui est déjà mis de côté pour d'autres
            $besoins = $d->lignes->filter(fn ($l) => $l->produit && ! $l->produit->est_kit)
                ->groupBy('produit_id')->map(fn ($ls) => ['produit' => $ls->first()->produit, 'q' => $ls->sum(fn ($l) => $l->quantite * ($l->facteur ?: 1))]);
            $deja = $this->reserves($besoins->keys()->all(), $d->id);
            foreach ($besoins as $id => $b) {
                $libre = round($b['produit']->stock - ($deja[$id] ?? 0), 2);
                if ($b['q'] > $libre) {
                    throw new OperationRefusee(sprintf('Pas assez de « %s » à mettre de côté : %s disponible(s) hors réservations, %s demandé(s).',
                        $b['produit']->designation, qte(max(0, $libre)), qte($b['q'])));
                }
            }
            $d->forceFill(['mis_de_cote_le' => now(), 'mis_de_cote_par' => $auteur->id, 'valable_jusqu_au' => $jusquau->toDateString()])->save();
            JournalActivite::noter('devis', "Devis {$d->numero} mis de côté pour {$d->nomClient()} jusqu'au {$jusquau->format('d/m/Y')}");

            return $d;
        });
    }

    public function liberer(Devis $devis): void
    {
        $devis->forceFill(['mis_de_cote_le' => null, 'mis_de_cote_par' => null])->save();
        JournalActivite::noter('devis', "Devis {$devis->numero} : marchandise remise en vente (mise de côté levée)");
    }
}
