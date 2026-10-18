<?php

namespace App\Http\Controllers;

use App\Models\AvanceSalaire;
use App\Models\Depense;
use App\Models\JournalActivite;
use App\Models\User;
use App\Exceptions\OperationRefusee;
use App\Services\AvancesSalaire;
use App\Services\CaisseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepenseController extends Controller
{
    public function index(Request $request)
    {
        $du = $request->du ?: now()->startOfMonth()->toDateString();
        $au = $request->au ?: now()->toDateString();
        $requete = Depense::whereDate('date_depense', '>=', $du)->whereDate('date_depense', '<=', $au)
            ->when($request->categorie, fn ($q) => $q->where('categorie', $request->categorie));

        $avances = app(AvancesSalaire::class)->suivi();

        return view('depenses.index', [
            // Dépenses nées d'un versement de commission : gérées depuis la page Commissions
            'issuesDeCommission' => \App\Models\CommissionVersee::whereNotNull('depense_id')->pluck('depense_id')->flip(),
            // Sorties d'argent des avances sur salaire : gérées depuis le bloc « Avances sur salaire »
            'issuesDAvance' => AvanceSalaire::pluck('depense_id')->flip(),
            'avances' => $avances,
            'avancesParEmploye' => $avances->mapWithKeys(fn ($l) => [$l['employe']?->id => $l['total']]),
            'employes' => User::where('boutique_id', boutique()->id)->where('est_super_admin', false)->where('actif', true)->orderBy('prenom')->get(),
            'depenses' => (clone $requete)->with('auteur')->latest('date_depense')->latest('id')->paginate(25)->withQueryString(),
            'total' => (int) (clone $requete)->sum('montant'),
            'parCategorie' => (clone $requete)->selectRaw("COALESCE(categorie, 'Autre') as cat, SUM(montant) as total")->groupBy('cat')->orderByDesc('total')->pluck('total', 'cat'),
            'du' => $du, 'au' => $au,
            'depenseEdition' => $request->modifier ? Depense::find($request->modifier) : null,
            // Charges fixes du mois : payées, à payer, en retard
            'charges' => app(\App\Services\ChargesFixes::class)->suivi(),
            'totalCharges' => app(\App\Services\ChargesFixes::class)->totalMensuel(),
            // Catégories prévues + catégories personnalisées saisies via « Autre »
            'categories' => collect(config('gestion.categories_depense'))
                ->merge(Depense::whereNotNull('categorie')->distinct()->orderBy('categorie')->pluck('categorie'))->unique()->values(),
        ]);
    }

    public function store(Request $request, CaisseService $caisse, AvancesSalaire $avances)
    {
        $charge = $request->filled('charge_fixe_id') ? \App\Models\ChargeFixe::findOrFail($request->integer('charge_fixe_id')) : null;
        // Salaire entièrement versé en avances : le paiement du mois peut être de 0 (il ne fait que retenir les avances)
        $aRetenir = $charge?->employe_id ? $avances->totalEnCours($charge->employe_id) : 0;
        $donnees = $this->valider($request, $aRetenir > 0 ? 0 : 1);
        boutique()->verifierPeriodeOuverte($donnees['date_depense'], 'enregistrer une dépense à cette date');
        // Une dépense en espèces sort du tiroir : la caisse de l'utilisateur doit être ouverte
        if ($donnees['mode'] === 'especes' && $donnees['montant'] > 0) {
            $caisse->verifierOuverte($request->user());
        }
        // Paiement d'une charge fixe : rattaché à la charge, jamais deux fois pour le même mois
        if ($charge) {
            if ($deja = app(\App\Services\ChargesFixes::class)->dejaPayee($charge, \Carbon\Carbon::parse($donnees['date_depense']))) {
                throw new OperationRefusee("« {$charge->motif} » est déjà payée pour ce mois (le ".$deja->date_depense->format('d/m/Y').', '.gnf($deja->montant).').');
            }
            $donnees['charge_fixe_id'] = $charge->id;
            if ($aRetenir) {
                $donnees['note'] = trim(($donnees['note'] ?? '')."\nNet versé après ".gnf($aRetenir).' d\'avance(s) déjà remise(s) dans le mois.');
            }
        }
        $d = DB::transaction(function () use ($donnees, $charge, $avances) {
            $d = Depense::create($donnees + ['user_id' => auth()->id()]);
            // Salaire d'un employé : ses avances en cours sont retenues (déjà sorties de la caisse, comptées une seule fois)
            if ($charge) {
                $avances->retenir($d, $charge);
            }

            return $d;
        });
        JournalActivite::noter('depense', "Dépense « {$d->motif} » de ".gnf($d->montant).($aRetenir ? ' (avances retenues : '.gnf($aRetenir).')' : ''));

        return back()->with('succes', $aRetenir
            ? 'Salaire payé : '.gnf($d->montant).' versé, '.gnf($aRetenir).' d\'avances retenues (total '.gnf($d->montant + $aRetenir).').'
            : 'Dépense de '.gnf($d->montant).' enregistrée.');
    }

    public function edit(Depense $depense)
    {
        return redirect()->route('depenses.index', ['modifier' => $depense->id]);
    }

    public function update(Request $request, Depense $depense, CaisseService $caisse)
    {
        $this->verifierModifiable($depense, $caisse);
        $donnees = $this->valider($request, AvanceSalaire::where('retenue_depense_id', $depense->id)->exists() ? 0 : 1);
        boutique()->verifierPeriodeOuverte($donnees['date_depense'], 'déplacer une dépense dans une période clôturée');
        if ($donnees['mode'] === 'especes' && ($depense->mode !== 'especes' || $depense->montant !== $donnees['montant'])) {
            $caisse->verifierOuverte($request->user());
        }
        $depense->update($donnees);
        JournalActivite::noter('depense', "Modification de la dépense « {$depense->motif} » : ".gnf($depense->montant));

        return redirect()->route('depenses.index')->with('succes', 'Dépense modifiée.');
    }

    public function destroy(Depense $depense, CaisseService $caisse, AvancesSalaire $avances)
    {
        $this->verifierModifiable($depense, $caisse);
        // Paiement de salaire supprimé : les avances qu'il retenait sont de nouveau à retenir
        DB::transaction(function () use ($depense, $avances) {
            $avances->liberer($depense);
            $depense->delete();
        });
        JournalActivite::noter('depense', "Suppression de la dépense « {$depense->motif} »");

        return back()->with('succes', 'Dépense supprimée.');
    }

    /**
     * Une dépense en espèces fait partie du rapport Z de la journée où elle a été saisie :
     * une fois cette caisse clôturée, la dépense est figée (sinon le rapport deviendrait faux).
     */
    private function verifierModifiable(Depense $depense, CaisseService $caisse): void
    {
        if (\App\Models\CommissionVersee::where('depense_id', $depense->id)->exists()) {
            throw new OperationRefusee('Cette dépense est le versement d\'une commission : annulez-le depuis la page Commissions (la dépense suivra).');
        }
        if (AvanceSalaire::where('depense_id', $depense->id)->exists()) {
            throw new OperationRefusee('Cette dépense est une avance sur salaire : annulez-la depuis le bloc « Avances sur salaire » (la dépense suivra).');
        }
        if ($depense->approvisionnement_id) {
            throw new OperationRefusee('Ces frais d\'approche sont déjà comptés dans le coût d\'achat des produits de la réception '
                .($depense->approvisionnement?->numero ?? '').' : ils ne se modifient pas.');
        }
        boutique()->verifierPeriodeOuverte($depense->date_depense, 'modifier ou supprimer cette dépense');
        if ($depense->mode === 'especes' && $depense->auteur && $caisse->estCloturee($depense->auteur, $depense->created_at)) {
            throw new OperationRefusee('Cette dépense en espèces appartient à une caisse déjà clôturée (le '.$depense->created_at->format('d/m/Y')
                .') : elle ne peut plus être modifiée ni supprimée. Enregistrez une opération de correction si nécessaire.');
        }
    }

    private function valider(Request $request, int $minimum = 1): array
    {
        $request->merge(['montant' => montant_saisi($request->montant), 'categorie' => choix_autre('categorie'), 'mode' => $request->mode ?: 'especes']);

        return $request->validate([
            'motif' => ['required', 'string', 'max:150'],
            'categorie' => ['nullable', 'string', 'max:60'],
            'montant' => ['required', 'integer', 'min:'.$minimum],
            'mode' => ['required', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'date_depense' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
