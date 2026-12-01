<?php

namespace App\Http\Controllers;

use App\Models\Ordonnance;
use App\Models\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Ordonnance d'une vente en pharmacie (Bloc 5 de docs/PROMPT_FINALISATION.md).
 * Rattachée à une vente déjà enregistrée, comme un numéro de série de garantie : jamais dans le
 * flux critique de la caisse (qui doit rester utilisable hors connexion).
 */
class OrdonnanceController extends Controller
{
    public function enregistrer(Request $request, Vente $vente)
    {
        $d = $request->validate([
            'prescripteur' => ['required', 'string', 'max:120'],
            'patient_nom' => ['nullable', 'string', 'max:120'],
            'numero' => ['nullable', 'string', 'max:60'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);
        $existante = $vente->ordonnance;
        if ($request->hasFile('photo')) {
            if ($existante?->photo) {
                Storage::disk('local')->delete($existante->photo);
            }
            $d['photo'] = $request->file('photo')->store('ordonnances/'.boutique()->id, 'local');
        }
        if ($existante) {
            $existante->update($d);
        } else {
            $d['user_id'] = $request->user()->id;
            $vente->ordonnance()->create($d);
        }

        return redirect()->to(route('ventes.show', $vente).'#ordonnance')->with('succes', 'Ordonnance enregistrée. Elle figure sur le reçu et la facture.');
    }

    public function photo(Ordonnance $ordonnance)
    {
        abort_unless($ordonnance->photo && Storage::disk('local')->exists($ordonnance->photo), 404);

        return Storage::disk('local')->response($ordonnance->photo);
    }
}
