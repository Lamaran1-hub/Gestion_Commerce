<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Produit;
use App\Models\Reparation;
use App\Services\ReparationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Écran métier Réparation (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class ReparationController extends Controller
{
    public function __construct(private ReparationService $service)
    {
    }

    public function index(Request $request)
    {
        $reparations = Reparation::with(['client', 'devis'])
            ->when($request->statut, fn ($q, $s) => $s === 'en_cours' ? $q->whereNotIn('statut', ['livre', 'annule']) : $q->where('statut', $s))
            ->when(! $request->statut, fn ($q) => $q->whereNotIn('statut', ['livre', 'annule']))
            ->latest('id')->paginate(25)->withQueryString();

        return view('reparations.index', ['reparations' => $reparations, 'statut' => $request->statut]);
    }

    public function create()
    {
        return view('reparations.create', ['clients' => Client::orderBy('nom')->get(['id', 'nom', 'prenom', 'telephone'])]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'client_id' => ['nullable', 'integer'],
            'client_nom' => ['nullable', 'string', 'max:120'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'appareil' => ['required', 'string', 'max:150'],
            'numero_serie' => ['nullable', 'string', 'max:80'],
            'panne' => ['required', 'string', 'max:1000'],
            'garantie_jours' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);
        $r = $this->service->creer($d, $request->user());

        return redirect()->route('reparations.show', $r)->with('succes', "Fiche {$r->numero} créée. Établissez le devis une fois le diagnostic fait.");
    }

    public function show(Reparation $reparation)
    {
        return view('reparations.show', ['r' => $reparation->load(['client', 'devis.lignes', 'devis.acomptes', 'auteur']),
            'produits' => Produit::where('actif', true)->orderBy('designation')->get(['id', 'designation', 'prix_vente', 'prix_achat', 'code_barre'])]);
    }

    public function etablirDevis(Request $request, Reparation $reparation)
    {
        $d = $request->validate([
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.produit_id' => ['required', 'integer'],
            'lignes.*.quantite' => ['required', 'numeric', 'min:0.01'],
            'lignes.*.prix_unitaire' => ['nullable'],
        ], ['lignes.required' => 'Ajoutez au moins une ligne (pièce ou main d\'œuvre) au devis.']);
        foreach ($d['lignes'] as &$l) {
            if (isset($l['prix_unitaire'])) {
                $l['prix_unitaire'] = montant_saisi($l['prix_unitaire']);
            }
        }
        $peutModifierPrix = $request->user()->aPermission('ventes.remise');
        $r = $this->service->etablirDevis($reparation, $d['lignes'], $peutModifierPrix, $request->user());

        return redirect()->route('reparations.show', $r)->with('succes', "Devis {$r->devis->numero} établi : ".gnf($r->devis->total_ttc).'.');
    }

    public function statut(Request $request, Reparation $reparation)
    {
        $d = $request->validate([
            'statut' => ['required', Rule::in(array_keys(\App\Models\Reparation::STATUTS))],
            'notes_diagnostic' => ['nullable', 'string', 'max:1000'],
        ]);
        $r = $this->service->changerStatut($reparation, $d['statut'], $d['notes_diagnostic'] ?? null, $request->user());

        return back()->with('succes', "Réparation {$r->numero} : {$r->libelleStatut()}.");
    }

    public function facturer(Request $request, Reparation $reparation)
    {
        $d = $request->validate([
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'montant_recu' => ['nullable'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        $d['montant_recu'] = isset($d['montant_recu']) && $d['montant_recu'] !== '' ? montant_saisi($d['montant_recu']) : null;
        $vente = $this->service->facturer($reparation, $d, $request->user());

        return redirect()->route('ventes.show', ['vente' => $vente, 'imprimer' => 1])->with('succes', "Réparation {$reparation->numero} livrée, facturée en vente {$vente->numero}.");
    }

    public function ticket(Reparation $reparation)
    {
        return view('reparations.ticket', ['r' => $reparation->load(['client', 'devis']), 'boutique' => boutique()]);
    }
}
