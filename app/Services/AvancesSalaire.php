<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\AvanceSalaire;
use App\Models\ChargeFixe;
use App\Models\Depense;
use App\Models\JournalActivite;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avances sur salaire : l'argent sort de la caisse le jour où l'employé le demande (dépense « Salaires »),
 * puis il est retenu sur le salaire du mois : le paiement de la charge fixe de l'employé est le net à verser.
 * Le total des dépenses « Salaires » du mois reste donc égal au salaire, sans double comptage.
 */
class AvancesSalaire
{
    /** Salaire mensuel de l'employé, s'il est déclaré en charge fixe (sert de plafond aux avances). */
    public function salaire(User $employe): ?ChargeFixe
    {
        return ChargeFixe::where('actif', true)->where('employe_id', $employe->id)->orderBy('id')->first();
    }

    public function totalEnCours(User|int $employe): int
    {
        return (int) AvanceSalaire::enCours()->where('employe_id', $employe instanceof User ? $employe->id : $employe)->sum('montant');
    }

    /**
     * Avances pas encore retenues, par employé, avec son salaire et ce qu'il lui reste à toucher.
     *
     * @return Collection<int, array{employe:User, avances:Collection, total:int, salaire:?ChargeFixe, reste:?int}>
     */
    public function suivi(): Collection
    {
        $salaires = ChargeFixe::where('actif', true)->whereNotNull('employe_id')->orderBy('id')->get()->unique('employe_id')->keyBy('employe_id');

        return AvanceSalaire::enCours()->with(['employe', 'auteur', 'depense'])->orderBy('created_at')->get()
            ->groupBy('employe_id')
            ->map(function (Collection $avances) use ($salaires) {
                $total = (int) $avances->sum('montant');
                $salaire = $salaires[$avances->first()->employe_id] ?? null;

                return ['employe' => $avances->first()->employe, 'avances' => $avances, 'total' => $total,
                    'salaire' => $salaire, 'reste' => $salaire ? $salaire->montant - $total : null];
            })->sortBy(fn ($l) => $l['employe']?->prenom)->values();
    }

    public function accorder(User $employe, int $montant, string $mode, ?string $motif, User $auteur): AvanceSalaire
    {
        if ($montant <= 0) {
            throw new OperationRefusee("Indiquez le montant de l'avance.");
        }
        // Jamais plus que le salaire du mois : sinon l'employé finirait par devoir de l'argent à la boutique
        if ($salaire = $this->salaire($employe)) {
            $deja = $this->totalEnCours($employe);
            if ($deja + $montant > $salaire->montant) {
                throw new OperationRefusee("{$employe->nomComplet()} a déjà reçu ".gnf($deja).' d\'avance sur un salaire de '.gnf($salaire->montant)
                    .' : il ne reste que '.gnf(max(0, $salaire->montant - $deja)).' possible ce mois-ci.');
            }
        }

        return DB::transaction(function () use ($employe, $montant, $mode, $motif, $auteur, $salaire) {
            $depense = Depense::create([
                'motif' => "Avance sur salaire — {$employe->nomComplet()}", 'categorie' => $salaire?->categorie ?: 'Salaires',
                'montant' => $montant, 'mode' => $mode, 'date_depense' => now()->toDateString(), 'note' => $motif, 'user_id' => $auteur->id,
            ]);
            $avance = AvanceSalaire::create(['employe_id' => $employe->id, 'montant' => $montant, 'motif' => $motif,
                'depense_id' => $depense->id, 'user_id' => $auteur->id]);
            JournalActivite::noter('depense', "Avance sur salaire de ".gnf($montant)." à {$employe->nomComplet()} (".libelle_mode($mode).')');

            return $avance;
        });
    }

    /** L'avance n'a pas encore été retenue : on l'annule (l'argent revient en caisse, la dépense disparaît). */
    public function annuler(AvanceSalaire $avance, User $auteur): void
    {
        if ($avance->retenue_depense_id) {
            throw new OperationRefusee('Cette avance a déjà été retenue sur le salaire payé le '.$avance->retenue?->date_depense?->format('d/m/Y')
                .' : supprimez d\'abord ce paiement de salaire si c\'est une erreur.');
        }
        DB::transaction(function () use ($avance, $auteur) {
            JournalActivite::noter('depense', 'Avance sur salaire annulée : '.gnf($avance->montant).' à '.$avance->employe?->nomComplet()." (par {$auteur->nomComplet()})");
            $avance->depense?->delete();
            $avance->delete();
        });
    }

    /**
     * Le salaire de l'employé vient d'être payé : ses avances en cours sont retenues dessus.
     *
     * @return int le total retenu
     */
    public function retenir(Depense $salaire, ChargeFixe $charge): int
    {
        if (! $charge->employe_id) {
            return 0;
        }
        $avances = AvanceSalaire::enCours()->where('employe_id', $charge->employe_id)->get();
        if ($avances->isEmpty()) {
            return 0;
        }
        AvanceSalaire::whereIn('id', $avances->pluck('id'))->update(['retenue_depense_id' => $salaire->id]);

        return (int) $avances->sum('montant');
    }

    /** Le paiement du salaire est supprimé : ses avances redeviennent à retenir. */
    public function liberer(Depense $salaire): int
    {
        return AvanceSalaire::where('retenue_depense_id', $salaire->id)->update(['retenue_depense_id' => null]);
    }
}
