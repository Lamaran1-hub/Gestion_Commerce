<?php

namespace App\Http\Controllers;

use App\Models\ClasseEcole;
use App\Models\Client;
use App\Models\Eleve;
use App\Models\Produit;
use App\Services\Echeanciers;
use App\Services\EcoleService;
use Illuminate\Http\Request;

/** Élèves, classes et frais de scolarité (Bloc 5 de docs/PROMPT_FINALISATION.md, métier École). */
class EcoleController extends Controller
{
    public function __construct(private EcoleService $service)
    {
    }

    public function classes()
    {
        return view('ecole.classes', ['classes' => ClasseEcole::withCount('eleves')->orderBy('nom')->get()]);
    }

    public function storeClasse(Request $request)
    {
        $d = $request->validate(['nom' => ['required', 'string', 'max:60'], 'niveau' => ['nullable', 'string', 'max:60']]);
        ClasseEcole::create($d);

        return back()->with('succes', "Classe « {$d['nom']} » ajoutée.");
    }

    public function index(Request $request)
    {
        $eleves = Eleve::with(['classe', 'responsable', 'vente'])->where('actif', true)
            ->when($request->classe_ecole_id, fn ($q, $id) => $q->where('classe_ecole_id', $id))
            ->orderBy('nom')->paginate(30)->withQueryString();

        return view('ecole.index', ['eleves' => $eleves, 'classes' => ClasseEcole::orderBy('nom')->get()]);
    }

    public function impayes()
    {
        $eleves = Eleve::with(['classe', 'responsable', 'vente'])->where('actif', true)
            ->whereHas('vente', fn ($q) => $q->avecReste())->get()->groupBy(fn ($e) => $e->classe->nom);

        return view('ecole.impayes', ['parClasse' => $eleves]);
    }

    public function create()
    {
        return view('ecole.create', ['classes' => ClasseEcole::orderBy('nom')->get(),
            'clients' => Client::orderBy('nom')->get(['id', 'nom', 'prenom', 'telephone']),
            'produits' => Produit::where('actif', true)->orderBy('designation')->get(['id', 'designation', 'prix_vente'])]);
    }

    public function store(Request $request)
    {
        $d = $this->validerInscription($request);
        $eleve = $this->service->inscrire($d);

        return redirect()->route('ecole.show', $eleve)->with('succes', "{$eleve->nomComplet()} inscrit(e). Échéancier de {$d['tranches']} mensualités établi.");
    }

    public function show(Eleve $eleve)
    {
        $eleve->load(['classe', 'responsable', 'vente']);
        $tranches = $eleve->vente ? app(Echeanciers::class)->tranches($eleve->vente) : collect();

        return view('ecole.show', ['eleve' => $eleve, 'tranches' => $tranches,
            'produits' => Produit::where('actif', true)->orderBy('designation')->get(['id', 'designation', 'prix_vente'])]);
    }

    public function renouveler(Request $request, Eleve $eleve)
    {
        $d = $request->validate([
            'produit_id' => ['required', 'integer'],
            'montant' => ['required'],
            'tranches' => ['required', 'integer', 'min:2', 'max:24'],
            'premiere_echeance' => ['required', 'date'],
        ]);
        $d['montant'] = montant_saisi($d['montant']);
        $eleve = $this->service->renouveler($eleve, $d);

        return redirect()->route('ecole.show', $eleve)->with('succes', 'Nouvelle année scolaire enregistrée.');
    }

    public function recu(Eleve $eleve)
    {
        $eleve->load(['classe', 'responsable', 'vente']);
        abort_unless($eleve->vente, 404);

        return view('ecole.recu', ['eleve' => $eleve, 'boutique' => boutique(), 'tranches' => app(Echeanciers::class)->tranches($eleve->vente)]);
    }

    private function validerInscription(Request $request): array
    {
        $d = $request->validate([
            'classe_ecole_id' => ['required', 'integer'],
            'client_id' => ['nullable', 'integer'],
            'parent_nom' => ['required_without:client_id', 'nullable', 'string', 'max:120'],
            'parent_telephone' => ['nullable', 'string', 'max:30'],
            'nom' => ['required', 'string', 'max:80'],
            'prenom' => ['nullable', 'string', 'max:80'],
            'date_naissance' => ['nullable', 'date'],
            'produit_id' => ['required', 'integer'],
            'montant' => ['required'],
            'tranches' => ['required', 'integer', 'min:2', 'max:24'],
            'premiere_echeance' => ['required', 'date'],
        ], ['parent_nom.required_without' => 'Choisissez un responsable existant ou saisissez son nom.']);
        $d['montant'] = montant_saisi($d['montant']);

        return $d;
    }
}
