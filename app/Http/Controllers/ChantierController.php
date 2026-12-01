<?php

namespace App\Http\Controllers;

use App\Models\Chantier;
use App\Models\Client;
use App\Models\Produit;
use App\Models\SituationChantier;
use App\Services\ChantierService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Chantiers, avancement et situations de travaux (Bloc 5 de docs/PROMPT_FINALISATION.md, métier BTP). */
class ChantierController extends Controller
{
    public function __construct(private ChantierService $service)
    {
    }

    public function index(Request $request)
    {
        $chantiers = Chantier::with('client')->withCount('situations')
            ->when($request->statut, fn ($q, $s) => $q->where('statut', $s))
            ->when(! $request->statut, fn ($q) => $q->where('statut', 'en_cours'))
            ->latest('id')->paginate(25)->withQueryString();

        return view('chantiers.index', ['chantiers' => $chantiers]);
    }

    public function create()
    {
        return view('chantiers.create', ['clients' => Client::orderBy('nom')->get(['id', 'nom', 'prenom', 'telephone'])]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'client_id' => ['nullable', 'integer'],
            'client_nom' => ['required_without:client_id', 'nullable', 'string', 'max:120'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'nom' => ['required', 'string', 'max:150'],
            'adresse' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'montant_marche' => ['required'],
        ], ['client_nom.required_without' => 'Choisissez un client ou saisissez son nom.']);
        $d['montant_marche'] = montant_saisi($d['montant_marche']);
        $chantier = $this->service->creer($d, $request->user());

        return redirect()->route('chantiers.show', $chantier)->with('succes', "Chantier {$chantier->numero} ouvert.");
    }

    public function show(Chantier $chantier)
    {
        return view('chantiers.show', ['c' => $chantier->load(['client', 'situations.vente']),
            'produits' => Produit::where('actif', true)->orderBy('designation')->get(['id', 'designation', 'prix_vente'])]);
    }

    public function storeSituation(Request $request, Chantier $chantier)
    {
        $d = $request->validate([
            'avancement_pct' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'date' => ['required', 'date'],
        ]);
        $this->service->enregistrerSituation($chantier, (float) $d['avancement_pct'], \Illuminate\Support\Carbon::parse($d['date']));

        return redirect()->route('chantiers.show', $chantier)->with('succes', 'Situation enregistrée : prête à facturer.');
    }

    public function facturerSituation(Request $request, SituationChantier $situation)
    {
        $d = $request->validate([
            'produit_id' => ['required', 'integer'],
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'montant_recu' => ['nullable'],
        ]);
        $d['montant_recu'] = isset($d['montant_recu']) && $d['montant_recu'] !== '' ? montant_saisi($d['montant_recu']) : null;
        $vente = $this->service->facturerSituation($situation, $d['produit_id'], $d, $request->user());

        return redirect()->route('ventes.show', ['vente' => $vente, 'imprimer' => 1])
            ->with('succes', "Situation n°{$situation->numero_situation} facturée en vente {$vente->numero}. Un échéancier peut être établi depuis cette vente si le client paie en plusieurs fois.");
    }
}
