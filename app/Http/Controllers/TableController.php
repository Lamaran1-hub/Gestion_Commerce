<?php

namespace App\Http\Controllers;

use App\Models\CommandeTable;
use App\Models\Produit;
use App\Models\TableRestaurant;
use App\Services\RestaurantService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Plan de salle et commandes par table (Bloc 5 de docs/PROMPT_FINALISATION.md, métier Restaurant / maquis). */
class TableController extends Controller
{
    public function __construct(private RestaurantService $service)
    {
    }

    public function index()
    {
        $tables = TableRestaurant::with('commandeOuverte.lignes')->orderBy('nom')->get();

        return view('tables.index', ['tables' => $tables]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'nom' => ['required', 'string', 'max:40'],
            'capacite' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        TableRestaurant::create($d);

        return back()->with('succes', "Table « {$d['nom']} » ajoutée.");
    }

    public function destroy(TableRestaurant $table)
    {
        if ($table->commandeOuverte) {
            return back()->with('erreur', 'Cette table a une addition en cours : facturez ou annulez-la avant de supprimer la table.');
        }
        $table->delete();

        return back()->with('succes', "Table « {$table->nom} » supprimée.");
    }

    public function show(Request $request, TableRestaurant $table)
    {
        $commande = $table->commandeOuverte()->with('lignes')->first();
        if (! $commande && $request->user()->can('ventes.creer')) {
            $commande = $this->service->ouvrir($table, null, $request->user());
        }

        return view('tables.show', ['table' => $table, 'commande' => $commande,
            'produits' => Produit::where('actif', true)->orderBy('designation')->get(['id', 'designation', 'prix_vente', 'prix_achat', 'code_barre'])]);
    }

    public function ajouterLignes(Request $request, CommandeTable $commande)
    {
        $d = $request->validate([
            'lignes' => ['required', 'array', 'min:1'],
            'lignes.*.produit_id' => ['required', 'integer'],
            'lignes.*.quantite' => ['required', 'numeric', 'min:0.01'],
            'lignes.*.prix_unitaire' => ['nullable'],
        ], ['lignes.required' => 'Ajoutez au moins un plat ou une boisson.']);
        foreach ($d['lignes'] as &$l) {
            if (isset($l['prix_unitaire'])) {
                $l['prix_unitaire'] = montant_saisi($l['prix_unitaire']);
            }
        }
        $this->service->ajouterLignes($commande, $d['lignes'], $request->user()->aPermission('ventes.remise'));

        return redirect()->route('tables.show', $commande->table_restaurant_id)->with('succes', 'Commande ajoutée à la table.');
    }

    public function ticketCuisine(CommandeTable $commande)
    {
        $lignes = $this->service->ticketCuisine($commande);

        return view('tables.ticket-cuisine', ['table' => $commande->table, 'lignes' => $lignes, 'boutique' => boutique()]);
    }

    public function facturer(Request $request, CommandeTable $commande)
    {
        $d = $request->validate([
            'ligne_ids' => ['nullable', 'array'],
            'ligne_ids.*' => ['integer'],
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'montant_recu' => ['nullable'],
        ]);
        $d['montant_recu'] = isset($d['montant_recu']) && $d['montant_recu'] !== '' ? montant_saisi($d['montant_recu']) : null;
        $vente = $this->service->facturer($commande, $d['ligne_ids'] ?? null, $d, $request->user());

        return redirect()->route('ventes.show', ['vente' => $vente, 'imprimer' => 1])->with('succes', 'Addition encaissée : vente '.$vente->numero.'.');
    }

    public function annuler(CommandeTable $commande)
    {
        $this->service->annuler($commande);

        return redirect()->route('tables.index')->with('succes', 'Table '.$commande->table->nom.' libérée.');
    }
}
