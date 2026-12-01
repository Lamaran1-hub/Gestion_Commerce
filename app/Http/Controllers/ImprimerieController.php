<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CommandeImpression;
use App\Models\Produit;
use App\Services\ImprimerieService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Écran métier Imprimerie (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class ImprimerieController extends Controller
{
    public function __construct(private ImprimerieService $service)
    {
    }

    public function index(Request $request)
    {
        $commandes = CommandeImpression::with(['client', 'devis'])
            ->when($request->statut, fn ($q, $s) => $s === 'en_cours' ? $q->whereNotIn('statut', ['livree', 'annulee']) : $q->where('statut', $s))
            ->when(! $request->statut, fn ($q) => $q->whereNotIn('statut', ['livree', 'annulee']))
            ->latest('id')->paginate(25)->withQueryString();

        return view('imprimerie.index', ['commandes' => $commandes]);
    }

    public function create()
    {
        return view('imprimerie.create', ['clients' => Client::orderBy('nom')->get(['id', 'nom', 'prenom', 'telephone'])]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'client_id' => ['nullable', 'integer'],
            'client_nom' => ['nullable', 'string', 'max:120'],
            'client_telephone' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'max:1000'],
            'quantite' => ['nullable', 'integer', 'min:1'],
        ]);
        $c = $this->service->creer($d, $request->user());

        return redirect()->route('imprimerie.show', $c)->with('succes', "Commande {$c->numero} créée. Établissez le devis.");
    }

    public function show(CommandeImpression $commande)
    {
        return view('imprimerie.show', ['c' => $commande->load(['client', 'devis.lignes', 'devis.acomptes']),
            'produits' => Produit::where('actif', true)->orderBy('designation')->get(['id', 'designation', 'prix_vente', 'prix_achat', 'code_barre'])]);
    }

    public function etablirDevis(Request $request, CommandeImpression $commande)
    {
        $d = $request->validate([
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.produit_id' => ['required', 'integer'],
            'lignes.*.quantite' => ['required', 'numeric', 'min:0.01'],
            'lignes.*.prix_unitaire' => ['nullable'],
        ], ['lignes.required' => 'Ajoutez au moins une ligne au devis.']);
        foreach ($d['lignes'] as &$l) {
            if (isset($l['prix_unitaire'])) {
                $l['prix_unitaire'] = montant_saisi($l['prix_unitaire']);
            }
        }
        $c = $this->service->etablirDevis($commande, $d['lignes'], $request->user()->aPermission('ventes.remise'), $request->user());

        return redirect()->route('imprimerie.show', $c)->with('succes', "Devis {$c->devis->numero} établi : ".gnf($c->devis->total_ttc).'.');
    }

    public function envoyerBat(Request $request, CommandeImpression $commande)
    {
        $request->validate(['fichier' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:8192']]);
        $c = $this->service->envoyerBat($commande, $request->file('fichier'));

        return back()->with('succes', "BAT de {$c->numero} envoyé au client pour validation.");
    }

    public function validerBat(Request $request, CommandeImpression $commande)
    {
        $d = $request->validate(['valide' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:200']]);
        $c = $this->service->validerBat($commande, $d['valide'], $d['note'] ?? null);

        return back()->with('succes', $d['valide'] ? "BAT de {$c->numero} validé : l'impression peut commencer." : "BAT refusé : ajustez le devis.");
    }

    public function statut(Request $request, CommandeImpression $commande)
    {
        $d = $request->validate(['statut' => ['required', Rule::in(array_keys(CommandeImpression::STATUTS))]]);
        $c = $this->service->changerStatut($commande, $d['statut']);

        return back()->with('succes', "Commande {$c->numero} : {$c->libelleStatut()}.");
    }

    public function facturer(Request $request, CommandeImpression $commande)
    {
        $d = $request->validate([
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'montant_recu' => ['nullable'],
        ]);
        $d['montant_recu'] = isset($d['montant_recu']) && $d['montant_recu'] !== '' ? montant_saisi($d['montant_recu']) : null;
        $vente = $this->service->facturer($commande, $d, $request->user());

        return redirect()->route('ventes.show', ['vente' => $vente, 'imprimer' => 1])
            ->with('succes', "Commande {$commande->numero} facturée en vente {$vente->numero}. Programmez la livraison depuis la vente si besoin.");
    }

    public function bat(CommandeImpression $commande)
    {
        abort_unless($commande->bat_fichier && Storage::disk('local')->exists($commande->bat_fichier), 404);

        return Storage::disk('local')->response($commande->bat_fichier);
    }
}
