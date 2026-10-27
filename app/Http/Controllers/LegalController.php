<?php

namespace App\Http\Controllers;

use App\Models\Plan;

/** Pages légales publiques du logiciel (éditeur) : mentions légales, conditions d'utilisation, confidentialité. */
class LegalController extends Controller
{
    public function mentions()
    {
        return view('legal.mentions');
    }

    public function conditions()
    {
        return view('legal.conditions', ['plans' => Plan::where('actif', true)->orderBy('prix_mensuel')->get()]);
    }

    public function confidentialite()
    {
        return view('legal.confidentialite');
    }
}
