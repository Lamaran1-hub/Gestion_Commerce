<?php

namespace App\Http\Controllers;

use App\Models\AvanceSalaire;
use App\Models\User;
use App\Services\AvancesSalaire;
use App\Services\CaisseService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Avances sur salaire : remises depuis la page Dépenses, retenues au paiement du salaire (charge fixe de l'employé). */
class AvanceSalaireController extends Controller
{
    public function store(Request $request, AvancesSalaire $avances, CaisseService $caisse)
    {
        $request->merge(['montant' => montant_saisi($request->montant), 'mode' => $request->mode ?: 'especes']);
        $d = $request->validate([
            'employe_id' => ['required', Rule::exists('users', 'id')->where('boutique_id', boutique()->id)->where('est_super_admin', 0)],
            'montant' => ['required', 'integer', 'min:1'],
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'motif' => ['nullable', 'string', 'max:150'],
        ], ['employe_id.required' => "Choisissez l'employé qui reçoit l'avance."]);
        boutique()->verifierPeriodeOuverte(now(), 'remettre une avance sur salaire');
        // Une avance en espèces sort du tiroir de celui qui la remet
        if ($d['mode'] === 'especes') {
            $caisse->verifierOuverte($request->user());
        }
        $employe = User::findOrFail($d['employe_id']);
        $a = $avances->accorder($employe, $d['montant'], $d['mode'], $d['motif'] ?? null, $request->user());

        return redirect()->to(route('depenses.index').'#avances')
            ->with('succes', 'Avance de '.gnf($a->montant)." remise à {$employe->nomComplet()} : elle sera retenue sur son salaire.")
            ->with('bon_avance', route('avances-salaire.bon', $a));
    }

    public function destroy(Request $request, AvanceSalaire $avance, AvancesSalaire $avances, CaisseService $caisse)
    {
        $depense = $avance->depense;
        if ($depense) {
            boutique()->verifierPeriodeOuverte($depense->date_depense, 'annuler cette avance');
            if ($depense->mode === 'especes' && $depense->auteur && $caisse->estCloturee($depense->auteur, $depense->created_at)) {
                throw new \App\Exceptions\OperationRefusee('Cette avance en espèces appartient à une caisse déjà clôturée (le '.$depense->created_at->format('d/m/Y')
                    .') : elle ne peut plus être annulée. Elle sera retenue sur le salaire.');
            }
        }
        $avances->annuler($avance, $request->user());

        return redirect()->to(route('depenses.index').'#avances')->with('succes', 'Avance annulée.');
    }

    /** Bon d'avance à faire signer par l'employé (ticket 80 mm). */
    public function bon(AvanceSalaire $avance, AvancesSalaire $avances)
    {
        $avance->load(['employe', 'auteur', 'depense', 'retenue']);
        $salaire = $avance->employe ? $avances->salaire($avance->employe) : null;

        return view('depenses.bon-avance', ['boutique' => boutique(), 'a' => $avance, 'salaire' => $salaire,
            'totalEnCours' => $avance->employe ? $avances->totalEnCours($avance->employe) : $avance->montant]);
    }
}
