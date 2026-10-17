<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Approvisionnement;
use App\Models\JournalActivite;
use App\Models\Produit;
use Illuminate\Support\Facades\DB;

class ApprovisionnementService
{
    public function __construct(private StockService $stock, private NumeroService $numeros)
    {
    }

    /** Libellés proposés pour les frais d'approche. */
    public const FRAIS = ['Transport', 'Dédouanement', 'Manutention', 'Chargement / déchargement', 'Magasinage'];

    /**
     * Répartit les frais d'approche sur les lignes, au prorata de leur valeur (par défaut) ou de la quantité reçue
     * (unités de base). Montants entiers ; la dernière ligne prend l'arrondi.
     *
     * @param  array<int, array{valeur:int, quantite:float}>  $lignes
     * @return array<int, int>
     */
    public static function repartirFrais(int $frais, array $lignes, string $repartition): array
    {
        if ($frais <= 0 || ! $lignes) {
            return array_fill_keys(array_keys($lignes), 0);
        }
        $poids = array_map(fn ($l) => $repartition === 'quantite' ? (float) $l['quantite'] : (float) $l['valeur'], $lignes);
        if (array_sum($poids) <= 0) {
            $poids = array_map(fn ($l) => (float) $l['quantite'], $lignes);   // marchandise offerte : à la quantité
        }
        $somme = array_sum($poids);
        $parts = [];
        $reparti = 0;
        $cles = array_keys($lignes);
        foreach ($cles as $n => $k) {
            $parts[$k] = $n === count($cles) - 1 ? $frais - $reparti : (int) floor($frais * $poids[$k] / $somme);
            $reparti += $parts[$k];
        }

        return $parts;
    }

    /** Réception de marchandise : augmente le stock et met à jour le prix d'achat (« Nouveau PAU »). */
    public function creer(array $donnees): Approvisionnement
    {
        return DB::transaction(function () use ($donnees) {
            $lignes = collect($donnees['lignes'] ?? [])->filter(fn ($l) => ($l['quantite'] ?? 0) > 0);
            if ($lignes->isEmpty()) {
                throw new OperationRefusee('Ajoutez au moins un produit reçu.');
            }
            boutique()?->verifierPeriodeOuverte($donnees['date_appro'] ?? now(), 'enregistrer une réception à cette date');

            $appro = Approvisionnement::create([
                'numero' => $this->numeros->suivant('appro', 'AP'),
                'fournisseur_id' => $donnees['fournisseur_id'] ?? null,
                'date_appro' => $donnees['date_appro'] ?? now()->toDateString(),
                'note' => $donnees['note'] ?? null,
                'user_id' => auth()->id(),
            ]);

            // Frais d'approche : répartis sur les lignes avant le calcul du coût
            $frais = collect($donnees['frais'] ?? [])->filter(fn ($f) => (int) ($f['montant'] ?? 0) > 0)->values();
            $totalFrais = (int) $frais->sum('montant');
            $repartition = ($donnees['repartition_frais'] ?? 'valeur') === 'quantite' ? 'quantite' : 'valeur';
            $produits = Produit::whereIn('id', $lignes->pluck('produit_id'))->get()->keyBy('id');
            $partsFrais = self::repartirFrais($totalFrais, $lignes->map(function ($l) use ($produits) {
                $p = $produits[$l['produit_id']] ?? null;
                $facteur = $p && ! empty($l['conditionnement']) && $p->aConditionnement() ? (float) $p->qte_conditionnement : 1.0;

                return ['valeur' => (int) round((int) $l['prix_achat_unitaire'] * (float) $l['quantite']), 'quantite' => (float) $l['quantite'] * $facteur];
            })->all(), $repartition);

            $total = 0;
            foreach ($lignes as $cle => $l) {
                $produit = Produit::findOrFail($l['produit_id']);
                $fraisLigne = $partsFrais[$cle] ?? 0;
                // Reçu à l'unité ou par conditionnement (10 cartons de 12 = 120 unités en stock)
                $parCond = ! empty($l['conditionnement']) && $produit->aConditionnement();
                $facteur = $parCond ? (float) $produit->qte_conditionnement : 1.0;
                $prixLigne = (int) $l['prix_achat_unitaire'];                  // prix de l'unité reçue (unité ou carton)
                $quantiteLigne = round((float) $l['quantite'], 2);
                $ligneTotal = (int) round($prixLigne * $quantiteLigne);
                $total += $ligneTotal;

                $appro->lignes()->create([
                    'produit_id' => $produit->id,
                    'designation' => $produit->designation.($parCond ? ' ('.$produit->libelleConditionnement().')' : ''),
                    'quantite' => $quantiteLigne,
                    'facteur' => $facteur,
                    'unite' => $parCond ? $produit->conditionnement : $produit->unite,
                    'prix_achat_unitaire' => $prixLigne,
                    'total' => $ligneTotal,
                    'frais' => $fraisLigne,
                    'date_peremption' => $l['date_peremption'] ?? null,
                ]);

                // Le coût et le stock sont tenus à l'unité de base
                $quantite = round($quantiteLigne * $facteur, 2);
                // Coût de revient de l'unité : prix payé au fournisseur + sa part des frais d'approche
                $pau = $quantite > 0 ? (int) round(($ligneTotal + $fraisLigne) / $quantite) : (int) round($prixLigne / $facteur);
                $stockAvant = max(0.0, (float) $produit->stock);
                $prixAchatAvant = (int) $produit->prix_achat;
                $this->stock->mouvement($produit, 'approvisionnement', $quantite, $appro, 'Approvisionnement '.$appro->numero);

                // Coût d'achat : dernier prix payé, ou coût moyen pondéré (stock existant + quantité reçue)
                $nouveauCout = $prixAchatAvant;
                if ($pau > 0) {
                    $nouveauCout = boutique()?->methode_cout === 'cmp' && $stockAvant > 0 && $prixAchatAvant > 0
                        ? (int) round(($stockAvant * $prixAchatAvant + $quantite * $pau) / ($stockAvant + $quantite))
                        : $pau;
                }
                $prixVente = ! empty($l['prix_vente']) ? (int) $l['prix_vente'] : (int) $produit->prix_vente;
                if (! boutique()?->vente_a_perte && $prixVente < $nouveauCout) {
                    throw new OperationRefusee("« {$produit->designation} » : le coût d'achat (".gnf($nouveauCout).') dépasse le prix de vente ('
                        .gnf($prixVente).'). Indiquez un nouveau prix de vente pour ce produit.');
                }
                if (! boutique()?->vente_a_perte && $produit->prix_gros && $produit->prix_gros < $nouveauCout) {
                    throw new OperationRefusee("« {$produit->designation} » : le coût d'achat (".gnf($nouveauCout).') dépasse le prix de gros ('
                        .gnf($produit->prix_gros).'). Mettez à jour le prix de gros du produit avant cette réception.');
                }
                \App\Models\HistoriquePrix::depuis('Réception '.$appro->numero,
                    fn () => $produit->update(['prix_achat' => $nouveauCout, 'prix_vente' => $prixVente]));
            }

            $appro->update(['total' => $total, 'frais' => $totalFrais, 'repartition_frais' => $totalFrais ? $repartition : null]);
            // Les frais sont payés au transporteur ou au transitaire : dépenses rattachées à la réception (sorties de caisse)
            foreach ($frais as $f) {
                $mode = $f['mode'] ?? 'especes';
                if ($mode === 'especes') {
                    app(CaisseService::class)->verifierOuverte(auth()->user());
                }
                \App\Models\Depense::create(['motif' => mb_substr(trim($f['libelle'] ?? '') ?: 'Frais d\'approche', 0, 120).' — réception '.$appro->numero,
                    'categorie' => 'Frais d\'approche', 'montant' => (int) $f['montant'], 'mode' => $mode, 'date_depense' => $appro->date_appro,
                    'user_id' => auth()->id(), 'approvisionnement_id' => $appro->id]);
            }
            // Réception d'une commande fournisseur : les quantités reçues sont imputées sur la commande
            if (! empty($donnees['commande_fournisseur_id'])) {
                $commande = \App\Models\CommandeFournisseur::findOrFail($donnees['commande_fournisseur_id']);
                $appro->update(['commande_fournisseur_id' => $commande->id]);
                app(CommandesFournisseur::class)->imputerReception($commande, $appro->load('lignes'));
            }
            // Règlement : comptant (par défaut), en partie ou à crédit
            $reglement = $donnees['reglement'] ?? 'comptant';
            $paye = match ($reglement) {
                'credit' => 0,
                'partiel' => min(max(0, (int) ($donnees['montant_paye'] ?? 0)), $total),
                default => $total,
            };
            if ($paye < $total && ! $appro->fournisseur_id) {
                throw new OperationRefusee('Une réception non payée (ou payée en partie) doit être rattachée à un fournisseur : choisissez-le.');
            }
            if ($paye < $total) {
                $echeance = $donnees['echeance'] ?? $appro->date_appro->copy()->addDays(DetteFournisseurService::ECHEANCE_PAR_DEFAUT_JOURS)->toDateString();
                $appro->update(['echeance' => $echeance]);
            }
            app(DetteFournisseurService::class)->payerReception($appro->refresh(), $paye, $donnees['mode_reglement'] ?? 'especes',
                $donnees['reference_reglement'] ?? null, auth()->user());

            JournalActivite::noter('approvisionnement', "Approvisionnement {$appro->numero} de ".gnf($total)
                .($totalFrais ? ' + frais d\'approche '.gnf($totalFrais).' (répartis '.($repartition === 'quantite' ? 'à la quantité' : 'à la valeur').')' : '')
                .($paye < $total ? ' — reste dû au fournisseur : '.gnf($total - $paye) : ''));

            return $appro->fresh('lignes');
        });
    }
}
