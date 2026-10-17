<?php

namespace App\Http\Controllers;

use App\Models\Campagne;
use App\Models\JournalActivite;
use App\Models\Produit;
use App\Services\Campagnes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Campagnes publicitaires : lien suivi vers la vitrine, produits mis en avant, budget et résultats. */
class CampagneController extends Controller
{
    public function index(Campagnes $service)
    {
        $campagnes = Campagne::with('produits:id,designation')->orderByDesc('actif')->latest('debut')->latest('id')->get();

        return view('campagnes.index', [
            'campagnes' => $campagnes,
            'resultats' => $service->resultats($campagnes),
            'produits' => Produit::where('actif', true)->where('en_vitrine', true)->where('prix_vente', '>', 0)->orderBy('designation')->get(['id', 'designation']),
            'vitrineOuverte' => boutique()->vitrine_active,
        ]);
    }

    private function valider(Request $request): array
    {
        $request->merge(['budget' => montant_saisi($request->budget ?? '')]);

        return $request->validate([
            'nom' => ['required', 'string', 'max:80'],
            'canal' => ['required', Rule::in(array_keys(Campagne::CANAUX))],
            'message' => ['nullable', 'string', 'max:200'],
            'budget' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'debut' => ['required', 'date'],
            'fin' => ['nullable', 'date', 'after_or_equal:debut'],
            'produits' => ['nullable', 'array', 'max:12'],
            'produits.*' => ['integer', Rule::exists('produits', 'id')->where('boutique_id', boutique()->id)],
        ], ['produits.max' => 'Mettez en avant 12 produits au plus.', 'fin.after_or_equal' => 'La date de fin doit suivre la date de début.']);
    }

    public function store(Request $request)
    {
        $d = $this->valider($request);
        $c = Campagne::create([...collect($d)->except('produits')->all(), 'budget' => $d['budget'] ?? 0,
            'code' => Campagne::nouveauCode(), 'user_id' => $request->user()->id]);
        $c->produits()->sync($d['produits'] ?? []);
        JournalActivite::noter('campagne', "Campagne « {$c->nom} » créée ({$c->libelleCanal()})");

        return redirect()->route('campagnes.index')->with('succes', "Campagne « {$c->nom} » créée : copiez son lien et partagez-le.")
            ->with('campagneCreee', $c->id);
    }

    public function update(Request $request, Campagne $campagne)
    {
        $d = $this->valider($request);
        $campagne->update([...collect($d)->except('produits')->all(), 'budget' => $d['budget'] ?? 0]);
        $campagne->produits()->sync($d['produits'] ?? []);

        return redirect()->route('campagnes.index')->with('succes', "Campagne « {$campagne->nom} » modifiée.");
    }

    public function basculer(Campagne $campagne)
    {
        $campagne->update(['actif' => ! $campagne->actif]);

        return back()->with('succes', $campagne->actif ? "Campagne « {$campagne->nom} » relancée." : "Campagne « {$campagne->nom} » arrêtée : son lien ouvre la vitrine sans bandeau et n'est plus compté.");
    }

    public function destroy(Campagne $campagne)
    {
        if ($campagne->commandes()->exists()) {
            return back()->with('erreur', "Cette campagne a déjà apporté des commandes : arrêtez-la plutôt, pour garder ses résultats.");
        }
        $campagne->delete();

        return back()->with('succes', "Campagne « {$campagne->nom} » supprimée.");
    }
}
