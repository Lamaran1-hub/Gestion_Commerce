<?php

namespace App\Services;

use App\Models\Campagne;
use App\Models\Devis;
use Illuminate\Support\Collection;

/**
 * Résultats des campagnes publicitaires : visites venues par le lien, commandes passées sur la vitrine,
 * ventes réellement conclues (commande transformée en vente non annulée) et ce que rapporte chaque franc dépensé.
 */
class Campagnes
{
    /** Clé de session : campagne retenue pour les commandes du visiteur sur cette boutique */
    public static function cleSession(int $boutiqueId): string
    {
        return 'vitrine_campagne_'.$boutiqueId;
    }

    /**
     * Visiteur arrivé par le lien d'une campagne en cours : compté une seule fois par session,
     * et la campagne est retenue pour sa commande (la dernière campagne suivie l'emporte).
     */
    public function arrivee(?string $code, int $boutiqueId): ?Campagne
    {
        $code = $code ? strtolower(trim($code)) : null;
        $campagne = $code ? Campagne::enCours()->with('produits:id')->where('code', $code)->first() : null;
        if (! $campagne) {
            $id = session(self::cleSession($boutiqueId));

            return $id ? Campagne::enCours()->with('produits:id')->find($id) : null;
        }
        $vues = session('campagnes_vues', []);
        if (! in_array($campagne->id, $vues, true)) {
            $campagne->increment('visites');
            session(['campagnes_vues' => [...$vues, $campagne->id]]);
        }
        session([self::cleSession($boutiqueId) => $campagne->id]);

        return $campagne;
    }

    /** Campagne à rattacher à une commande de la vitrine (encore en cours), sinon null. */
    public function pourCommande(int $boutiqueId): ?int
    {
        $id = session(self::cleSession($boutiqueId));

        return $id && Campagne::enCours()->whereKey($id)->exists() ? (int) $id : null;
    }

    /**
     * Résultats par campagne : [id => visites, commandes, commande (montant), ventes, ca, taux, cout_commande, retour]
     * retour = chiffre d'affaires conclu pour 1 GNF de budget (null sans budget).
     */
    public function resultats(Collection $campagnes): array
    {
        $commandes = Devis::whereIn('campagne_id', $campagnes->pluck('id'))->with('vente:id,total_ttc,statut')
            ->get(['id', 'campagne_id', 'total_ttc', 'vente_id'])->groupBy('campagne_id');

        return $campagnes->mapWithKeys(function (Campagne $c) use ($commandes) {
            $liste = $commandes->get($c->id, collect());
            $conclues = $liste->filter(fn ($d) => $d->vente && $d->vente->statut !== 'annulee');
            $ca = (int) $conclues->sum(fn ($d) => $d->vente->total_ttc);
            $nb = $liste->count();

            return [$c->id => [
                'visites' => $c->visites,
                'commandes' => $nb,
                'commande' => (int) $liste->sum('total_ttc'),
                'ventes' => $conclues->count(),
                'ca' => $ca,
                'taux' => $c->visites ? round($nb * 100 / $c->visites, 1) : null,
                'cout_commande' => $c->budget && $nb ? intdiv($c->budget, $nb) : null,
                'retour' => $c->budget ? round($ca / $c->budget, 1) : null,
            ]];
        })->all();
    }
}
