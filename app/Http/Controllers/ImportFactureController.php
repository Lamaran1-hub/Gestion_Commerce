<?php

namespace App\Http\Controllers;

use App\Services\ImportFactureIa;
use Illuminate\Http\Request;

/**
 * Import d'une facture fournisseur par IA (Bloc 8 de docs/PROMPT_FINALISATION.md), étape optionnelle :
 * une photo/PDF propose des lignes de réception, toujours vérifiées et validées par l'utilisateur sur le
 * formulaire normal de réception (ApprovisionnementController::create/store) avant toute écriture.
 */
class ImportFactureController extends Controller
{
    private const SESSION = 'import_facture_ia';

    public function create()
    {
        return view('approvisionnements.import-ia', ['iaActive' => ImportFactureIa::active()]);
    }

    public function apercu(Request $request, ImportFactureIa $service)
    {
        abort_unless(ImportFactureIa::active(), 404);
        $request->validate(['fichier' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192']], [
            'fichier.mimes' => 'Choisissez une photo (jpg, png, webp) ou un PDF de la facture.',
        ]);

        $analyse = $service->analyser($request->file('fichier'));
        if (! $analyse['lignes'] && ! $analyse['non_reconnues']) {
            return back()->with('erreur', "Aucune ligne n'a été reconnue sur ce document. Vérifiez la photo (netteté, cadrage) ou saisissez la réception à la main.");
        }
        session([self::SESSION => $analyse]);

        return redirect()->route('approvisionnements.create');
    }
}
