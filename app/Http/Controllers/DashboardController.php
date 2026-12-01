<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Depense;
use App\Models\LigneVente;
use App\Models\Paiement;
use App\Models\Produit;
use App\Models\Vente;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public const PERIODES = ['jour' => "Aujourd'hui", 'semaine' => '7 derniers jours', 'mois' => 'Ce mois', 'annee' => 'Cette année'];

    public function __invoke(Request $request)
    {
        if (! $request->user()->aPermission('dashboard.voir')) {
            return redirect()->route($request->user()->aPermission('ventes.creer') ? 'ventes.create' : 'produits.index');
        }

        $periode = array_key_exists($request->periode, self::PERIODES) ? $request->periode : 'mois';
        [$du, $au] = self::bornes($periode);

        // Bascule boutique courante / tout le réseau, réservée au gérant de plusieurs boutiques (même principe que /rapports)
        $reseau = $request->user()->boutiquesAccessibles()->count() > 1;
        $ids = ($reseau && $request->portee === 'reseau') ? $request->user()->boutiquesAccessibles()->pluck('id') : null;
        $portee = fn ($q) => $ids ? $q->withoutGlobalScope('boutique')->whereIn('boutique_id', $ids) : $q;

        $indicateurs = $this->resume($du, $au, $ids, $portee) + [
            'credits' => (int) $portee(Vente::avecReste())->sum(DB::raw('total_ttc - montant_paye')),
            'nb_clients' => $portee(Client::query())->count(),
            'valeur_stock' => (int) $portee(Produit::stockables())->where('stock', '>', 0)->sum(DB::raw('stock * prix_achat')),
        ];
        // Au franc près, toujours « aujourd'hui » : ne dépend jamais de la période choisie pour le reste du tableau de bord
        [$duJour, $auJour] = self::bornes('jour');
        $jour = $this->resume($duJour, $auJour, $ids, $portee);

        $objectifs = app(\App\Services\Objectifs::class);
        $voirEquipe = fonction('equipe') && $request->user()->aPermission('utilisateurs.gerer');

        return view('dashboard', [
            'objectif' => $objectifs->boutique(),
            'equipe' => $voirEquipe ? $objectifs->equipe() : collect(),
            'periode' => $periode,
            'periodes' => self::PERIODES,
            'reseau' => $reseau,
            'portee' => $ids ? 'reseau' : 'boutique',
            'i' => $indicateurs,
            'jour' => $jour,
            'septJours' => $this->septJours($portee),
            'graphique' => $this->ventesParMois($portee),
            'topProduits' => $this->topProduits($du, $au, $ids),
            'alertes' => $portee(Produit::where('actif', true))->enAlerte()->orderBy('stock')->limit(8)->get(),
            'nbAlertes' => $portee(Produit::where('actif', true))->enAlerte()->count(),
            // Charges fixes en retard ou dues dans les 7 jours
            'chargesAPayer' => $request->user()->aPermission('depenses.gerer') ? app(\App\Services\ChargesFixes::class)->aPayer() : collect(),
            // Inventaire tournant : rappel tant que personne n'a compté aujourd'hui
            'aCompter' => $request->user()->aPermission('stock.ajuster') && ! Produit::where('compte_le', '>=', today())->exists()
                ? app(\App\Services\InventaireTournant::class)->duJour()->count() : 0,
            // Caissiers avec des manques répétés sur 30 jours
            'caissesASurveiller' => $request->user()->aPermission('rapports.voir') ? app(\App\Services\SuiviEcarts::class)->aSurveiller() : collect(),
            'aPointer' => $request->user()->aPermission('tresorerie.gerer') ? app(\App\Services\PointagePaiements::class)->rappel() : null,
            'dernieresVentes' => $portee(Vente::with('client'))->latest('date_vente')->limit(6)->get(),
            'parMode' => $portee(Paiement::query())->whereBetween('date_paiement', [$du, $au])
                ->whereHas('vente', fn ($q) => ($ids ? $q->withoutGlobalScope('boutique') : $q)->where('statut', 'validee'))
                ->select('mode', DB::raw('SUM(montant) as total'))->groupBy('mode')->pluck('total', 'mode'),
        ]);
    }

    /** @return array{0:Carbon,1:Carbon} */
    public static function bornes(string $periode): array
    {
        return match ($periode) {
            'jour' => [now()->startOfDay(), now()->endOfDay()],
            'semaine' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            'annee' => [now()->startOfYear(), now()->endOfDay()],
            default => [now()->startOfMonth(), now()->endOfDay()],
        };
    }

    /** Chiffre d'affaires, marge, dépenses et bénéfice sur une période (réutilisé pour la période choisie et pour « aujourd'hui »). */
    private function resume(Carbon $du, Carbon $au, ?Collection $ids, \Closure $portee): array
    {
        $ventes = $portee(Vente::validees())->whereBetween('date_vente', [$du, $au]);
        $ca = (int) (clone $ventes)->sum('total_ttc');
        $nbVentes = (clone $ventes)->count();

        $cout = LigneVente::join('ventes', 'ventes.id', '=', 'lignes_vente.vente_id')->where('ventes.statut', 'validee')
            ->whereBetween('ventes.date_vente', [$du, $au])
            ->when($ids, fn ($q) => $q->whereIn('ventes.boutique_id', $ids), fn ($q) => $q->where('ventes.boutique_id', boutique()->id))
            ->sum(DB::raw('lignes_vente.prix_achat * lignes_vente.quantite'));
        // Marge = chiffre d'affaires hors taxe (remise déduite) − coût d'achat : juste en prix HT comme en prix TTC
        $marge = (int) ((clone $ventes)->sum(DB::raw('total_ttc - total_tva')) - $cout);

        $depenses = (int) $portee(Depense::charges())->whereDate('date_depense', '>=', $du->toDateString())->whereDate('date_depense', '<=', $au->toDateString())->sum('montant');

        $encaisse = (int) $portee(Paiement::query())->whereBetween('date_paiement', [$du, $au])
            ->whereHas('vente', fn ($q) => ($ids ? $q->withoutGlobalScope('boutique') : $q)->where('statut', 'validee'))->sum('montant');

        return [
            'ca' => $ca, 'nb_ventes' => $nbVentes, 'panier_moyen' => $nbVentes ? intdiv($ca, $nbVentes) : 0,
            'marge' => $marge, 'depenses' => $depenses, 'benefice' => $marge - $depenses, 'encaisse' => $encaisse,
        ];
    }

    /** Chiffre d'affaires des 12 derniers mois (ancien FI_GraphMontantVentesPaMois). */
    private function ventesParMois(\Closure $portee): array
    {
        $debut = now()->startOfMonth()->subMonths(11);
        $ventes = $portee(Vente::validees())->where('date_vente', '>=', $debut)->get(['date_vente', 'total_ttc'])
            ->groupBy(fn ($v) => $v->date_vente->format('Y-m'))
            ->map(fn ($g) => $g->sum('total_ttc'));

        $mois = [];
        for ($d = $debut->copy(); $d <= now(); $d->addMonth()) {
            $mois[] = ['label' => ucfirst($d->locale('fr')->isoFormat('MMM YY')), 'total' => (int) ($ventes[$d->format('Y-m')] ?? 0)];
        }

        return $mois;
    }

    /** Ventes des 7 derniers jours, jour par jour (petites barres dessinées à la main dans la vue, pas de librairie). */
    private function septJours(\Closure $portee): array
    {
        $debut = now()->subDays(6)->startOfDay();
        $ventes = $portee(Vente::validees())->where('date_vente', '>=', $debut)->get(['date_vente', 'total_ttc'])
            ->groupBy(fn ($v) => $v->date_vente->toDateString());

        $jours = [];
        for ($d = $debut->copy(); $d <= now(); $d->addDay()) {
            $jours[] = ['label' => $d->locale('fr')->isoFormat('ddd'), 'total' => (int) ($ventes[$d->toDateString()] ?? collect())->sum('total_ttc')];
        }

        return $jours;
    }

    private function topProduits(Carbon $du, Carbon $au, ?Collection $ids)
    {
        return LigneVente::join('ventes', 'ventes.id', '=', 'lignes_vente.vente_id')->where('ventes.statut', 'validee')
            ->whereBetween('ventes.date_vente', [$du, $au])
            ->when($ids, fn ($q) => $q->whereIn('ventes.boutique_id', $ids), fn ($q) => $q->where('ventes.boutique_id', boutique()->id))
            ->select('lignes_vente.designation', DB::raw('SUM(lignes_vente.quantite) as quantite'), DB::raw('SUM(lignes_vente.total) as total'))
            ->groupBy('lignes_vente.designation')->orderByDesc('total')->limit(5)->get();
    }
}
