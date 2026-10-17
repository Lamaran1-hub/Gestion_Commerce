<?php

namespace App\Http\Controllers;

use App\Models\ClotureCaisse;
use App\Models\PrelevementCaisse;
use App\Models\User;
use App\Services\CaisseService;
use Illuminate\Http\Request;

/** Point de caisse du jour, clôture (rapport Z) et historique. */
class ClotureCaisseController extends Controller
{
    public function __construct(private CaisseService $caisse)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $voitTout = $user->aPermission('rapports.voir');
        $du = $request->du ?: now()->startOfMonth()->toDateString();
        $au = $request->au ?: now()->toDateString();

        $clotures = ClotureCaisse::with(['caissier', 'auteur'])
            ->whereDate('jour', '>=', $du)->whereDate('jour', '<=', $au)
            ->when(! $voitTout, fn ($q) => $q->where('user_id', $user->id))
            ->when($voitTout && $request->caissier, fn ($q) => $q->where('user_id', $request->caissier))
            ->latest('jour')->latest('id')->paginate(30)->withQueryString();

        return view('caisse.clotures', [
            'clotures' => $clotures,
            'voitTout' => $voitTout,
            'caissiers' => $voitTout ? User::where('boutique_id', boutique()->id)->orderBy('prenom')->get() : collect(),
            'ecartTotal' => (int) (clone $clotures->getCollection())->sum('ecart'),
            'parCaissier' => $voitTout ? app(\App\Services\SuiviEcarts::class)->parCaissier($du, $au) : collect(),
            'seuilManques' => app(\App\Services\SuiviEcarts::class)->seuilManques(),
            'ouverteAujourdhui' => ! $this->caisse->estCloturee($user),
            'du' => $du, 'au' => $au,
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();
        if ($existante = ClotureCaisse::where('user_id', $user->id)->whereDate('jour', now()->toDateString())->first()) {
            return redirect()->route('clotures.show', $existante)->with('info', "Votre caisse est déjà clôturée aujourd'hui.");
        }

        return view('caisse.cloturer', ['bilan' => $this->caisse->bilan($user, now()), 'prelevements' => $this->caisse->prelevements($user),
            'responsables' => app(\App\Services\AccordResponsable::class)->responsables(), 'plafond' => (int) boutique()->plafond_tiroir,
            'releves' => $this->caisse->relevesPossibles($user)]);
    }

    public function store(Request $request)
    {
        $request->merge(['especes_comptees' => montant_saisi($request->especes_comptees),
            'laisse_en_caisse' => $request->filled('laisse_en_caisse') ? montant_saisi($request->laisse_en_caisse) : null]);
        $d = $request->validate([
            'especes_comptees' => ['required', 'integer', 'min:0'],
            'billetage' => ['nullable', 'array'],
            'billetage.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'laisse_en_caisse' => ['nullable', 'integer', 'min:0'],
            'remis_a' => ['nullable', 'integer'],
            'devises_comptees' => ['nullable', 'array'],
            'devises_comptees.*' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'motif' => ['nullable', 'string', 'max:150'],
            'motif_autre' => ['nullable', 'string', 'max:150'],
            'note' => ['nullable', 'string', 'max:500'],
        ], ['especes_comptees.required' => 'Indiquez le montant des espèces comptées dans le tiroir.']);

        $cloture = $this->caisse->cloturer($request->user(), $d['especes_comptees'], choix_autre('motif'), $d['note'] ?? null, $request->user(), $d['billetage'] ?? null, $d['devises_comptees'] ?? null, $d['laisse_en_caisse'] ?? null, $d['remis_a'] ?? null);

        return redirect()->route('clotures.show', $cloture)->with('succes', 'Caisse clôturée : '.$cloture->libelleEcart().'.'
            .($cloture->remis_a ? ' Tiroir remis à '.$cloture->releve?->nomComplet().' avec '.gnf($cloture->laisse_en_caisse).' : ce sera son fond de caisse.' : ''));
    }

    /** Fond de caisse du matin : la monnaie mise dans le tiroir avant la première vente. */
    public function fond(Request $request)
    {
        $request->merge(['montant' => montant_saisi($request->montant)]);
        $d = $request->validate(['montant' => ['required', 'integer', 'min:0', 'max:1000000000']],
            ['montant.required' => 'Indiquez la monnaie mise dans le tiroir (0 s\'il est vide).']);
        $fond = $this->caisse->declarerFond($request->user(), $d['montant'], $request->user());

        return back()->with('succes', 'Fond de caisse : '.gnf($fond->montant).'. Il sera compté dans les espèces attendues à la clôture.');
    }

    /** Prélèvement en cours de journée : le surplus du tiroir est remis au responsable, qui confirme avec son code. */
    public function prelever(Request $request)
    {
        $request->merge(['montant' => montant_saisi($request->montant)]);
        $d = $request->validate([
            'montant' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['montant.required' => 'Indiquez le montant retiré du tiroir.', 'montant.min' => 'Indiquez le montant retiré du tiroir.']);
        $p = $this->caisse->prelever($request->user(), $d['montant'], $d['note'] ?? null, accord_responsable($request));

        return back()->with('succes', 'Prélèvement de '.gnf($p->montant).' remis à '.$p->responsable?->nomComplet().' : il est retiré des espèces attendues à la clôture.');
    }

    public function annulerPrelevement(Request $request, PrelevementCaisse $prelevement)
    {
        $this->caisse->annulerPrelevement($prelevement, $request->user());

        return back()->with('succes', 'Prélèvement de '.gnf($prelevement->montant).' annulé.');
    }

    public function show(Request $request, ClotureCaisse $cloture)
    {
        abort_unless($cloture->user_id === $request->user()->id || $request->user()->aPermission('rapports.voir'), 403);

        return view('caisse.rapport-z', ['c' => $cloture->load(['caissier', 'auteur', 'releve']),
            'fondAttendu' => $cloture->caissier ? $this->caisse->fondAttendu($cloture->caissier, $cloture->jour) : null]);
    }

    public function destroy(Request $request, ClotureCaisse $cloture)
    {
        $this->caisse->rouvrir($cloture, $request->user());

        return redirect()->route('clotures.index')->with('succes', "Caisse de {$cloture->caissier?->nomComplet()} rouverte : elle devra être clôturée à nouveau en fin de journée.");
    }
}
