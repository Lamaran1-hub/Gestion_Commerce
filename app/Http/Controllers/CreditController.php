<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Vente;
use App\Services\VenteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Suivi des crédits clients (ancienne fenêtre FI_Credit) : qui doit combien, et pour quand. */
class CreditController extends Controller
{
    public function index(Request $request)
    {
        $aujourdhui = now()->toDateString();
        $semaine = now()->addDays(7)->toDateString();
        $soldes = Vente::avecReste()->whereNotNull('client_id')
            ->select('client_id', DB::raw('SUM(total_ttc - montant_paye) as du'), DB::raw('COUNT(*) as nb'), DB::raw('MIN(date_vente) as plus_ancienne'),
                DB::raw('MIN(echeance) as prochaine_echeance'))
            ->selectRaw('SUM(CASE WHEN echeance < ? THEN total_ttc - montant_paye ELSE 0 END) as en_retard', [$aujourdhui])
            ->groupBy('client_id')->get()
            // Triés par montant dû (le plus gros d'abord), puis par ancienneté (la plus vieille dette non soldée d'abord)
            ->sortBy([['du', 'desc'], ['plus_ancienne', 'asc']])->values();

        $clients = Client::whereIn('id', $soldes->pluck('client_id'))->recherche($request->q)->get()->keyBy('id');
        $soldes = $soldes->filter(fn ($s) => $clients->has($s->client_id));
        $vue = $request->vue;
        $compter = [
            'retard' => $soldes->filter(fn ($s) => $s->en_retard > 0)->count(),
            'semaine' => $soldes->filter(fn ($s) => $s->en_retard == 0 && $s->prochaine_echeance && $s->prochaine_echeance <= $semaine)->count(),
        ];
        $soldes = match ($vue) {
            'retard' => $soldes->filter(fn ($s) => $s->en_retard > 0),
            'semaine' => $soldes->filter(fn ($s) => $s->en_retard == 0 && $s->prochaine_echeance && $s->prochaine_echeance <= $semaine),
            default => $soldes,
        };

        return view('credits.index', [
            'soldes' => $soldes,
            'clients' => $clients,
            'total' => (int) $soldes->sum('du'),
            'totalRetard' => (int) $soldes->sum('en_retard'),
            'vue' => $vue,
            'compter' => $compter,
        ]);
    }

    public function store(Request $request, Client $client, VenteService $service)
    {
        $d = $request->validate([
            'montant' => ['required'],
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $montant = $service->encaisserClient($client, montant_saisi($d['montant']), $d['mode'], reference_paiement());

        return back()->with('succes', 'Versement de '.gnf($montant).' enregistré pour '.$client->nomComplet().'.');
    }

    /** Échéancier : le reste à payer en tranches datées (vente à tempérament). */
    public function echeancier(Request $request, Vente $vente, \App\Services\Echeanciers $echeanciers)
    {
        $d = $request->validate([
            'tranches' => ['required', 'integer', 'min:2', 'max:'.\App\Services\Echeanciers::MAX_TRANCHES],
            'premiere' => ['required', 'date'],
            'periode' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Echeanciers::PERIODES))],
        ], ['premiere.required' => 'Choisissez la date de la première tranche.']);
        $lignes = $echeanciers->etablir($vente, (int) $d['tranches'], \Illuminate\Support\Carbon::parse($d['premiere']), $d['periode']);

        return redirect()->to(route('ventes.show', $vente).'#echeancier')->with('succes', "Échéancier établi : {$lignes->count()} tranches, la première de "
            .gnf($lignes->first()->montant).' avant le '.$lignes->first()->date->format('d/m/Y').'.');
    }

    public function supprimerEcheancier(Vente $vente, \App\Services\Echeanciers $echeanciers)
    {
        $echeanciers->supprimer($vente);

        return redirect()->to(route('ventes.show', $vente).'#echeance')->with('succes', 'Échéancier supprimé : la vente garde une seule date de paiement ('
            .($vente->echeance?->format('d/m/Y') ?? '—').').');
    }

    /** Le client demande un délai : nouvelle date de paiement promise. */
    public function echeance(Request $request, Vente $vente, VenteService $service)
    {
        $d = $request->validate(['echeance' => ['required', 'date'], 'motif' => ['nullable', 'string', 'max:150']],
            ['echeance.required' => 'Choisissez la nouvelle date de paiement.']);
        $service->reporterEcheance($vente, $d['echeance'], $d['motif'] ?? null);

        return back()->with('succes', "{$vente->numero} : à payer avant le ".$vente->fresh()->echeance->format('d/m/Y').'.');
    }
}
