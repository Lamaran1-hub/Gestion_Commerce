<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Emballage;
use App\Models\MouvementEmballage;
use App\Models\Vente;
use App\Services\Consignes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Emballages consignés : types d'emballage, règlement sur la vente, retour des vides, emballages gardés ou cassés. */
class ConsigneController extends Controller
{
    public function __construct(private Consignes $service)
    {
    }

    public function index(Request $request)
    {
        $emballages = Emballage::orderByDesc('actif')->orderBy('nom')->get();
        $chez = $this->service->chezLesClients();
        $clients = Client::whereIn('id', $chez->pluck('client_id')->unique())->get()->keyBy('id');

        return view('consignes.index', [
            'emballages' => $emballages,
            'actifs' => $emballages->where('actif', true)->values(),
            'chez' => $chez->sortBy(fn ($r) => ($clients[$r->client_id] ?? null)?->nomComplet())->values(),
            'clientsChez' => $clients,
            'parEmballage' => $emballages->keyBy('id'),
            'consigneDetenue' => $this->service->consigneDetenue(),
            'clients' => Client::orderBy('nom')->get(['id', 'nom', 'prenom', 'telephone']),
            'mouvements' => MouvementEmballage::with(['emballage:id,nom', 'client:id,nom,prenom', 'vente:id,numero', 'auteur:id,prenom,nom'])->latest('id')->limit(30)->get(),
            'choixClient' => (int) $request->query('client') ?: null,
            'choixEmballage' => (int) $request->query('emballage') ?: null,
        ]);
    }

    public function storeEmballage(Request $request)
    {
        $d = $request->validate([
            'nom' => ['required', 'string', 'max:80', Rule::unique('emballages')->where('boutique_id', boutique()->id)],
            'consigne' => ['required'],
        ], ['nom.unique' => 'Cet emballage existe déjà.']);
        $d['consigne'] = montant_saisi($d['consigne']);
        if ($d['consigne'] < 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['consigne' => 'Indiquez le montant de la consigne.']);
        }
        $e = Emballage::create($d);
        \App\Models\JournalActivite::noter('consigne', "Emballage consigné créé : {$e->nom}, consigne ".gnf($e->consigne));

        return redirect()->to(route('consignes.index').'#emballages')->with('succes', "Emballage « {$e->nom} » créé. Liez-le aux produits concernés (fiche produit).");
    }

    public function updateEmballage(Request $request, Emballage $emballage)
    {
        $d = $request->validate([
            'nom' => ['required', 'string', 'max:80', Rule::unique('emballages')->where('boutique_id', boutique()->id)->ignore($emballage->id)],
            'consigne' => ['required'],
        ]);
        $d['consigne'] = montant_saisi($d['consigne']);
        if ($d['consigne'] < 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['consigne' => 'Indiquez le montant de la consigne.']);
        }
        $d['actif'] = $request->boolean('actif');
        $avant = $emballage->consigne;
        $emballage->update($d);
        \App\Models\JournalActivite::noter('consigne', "Emballage {$emballage->nom} modifié".($avant !== $emballage->consigne ? ' : consigne '.gnf($avant).' → '.gnf($emballage->consigne) : '')
            .($emballage->actif ? '' : ' (désactivé)'));

        return redirect()->to(route('consignes.index').'#emballages')->with('succes', "Emballage « {$emballage->nom} » enregistré.");
    }

    /** Règlement des emballages d'une vente : échange de vides, consigne payée ou prêt. */
    public function vente(Request $request, Vente $vente)
    {
        $d = $request->validate([
            'emballage_id' => ['required', 'integer'],
            'quantite' => ['required', 'integer', 'min:1'],
            'choix' => ['required', Rule::in(['echange', 'consigne', 'pret'])],
            'mode' => ['nullable', Rule::in(array_keys(config('gestion.modes_paiement')))],
        ]);
        $e = Emballage::findOrFail($d['emballage_id']);
        $m = $this->service->reglerVente($vente, $e, (int) $d['quantite'], $d['choix'], $d['mode'] ?? null, $request->user());

        return redirect()->to(route('ventes.show', $vente).'#consignes')->with('succes', "{$d['quantite']} {$e->nom} : ".mb_strtolower($m->libelle())
            .($m->montant ? ' — '.gnf($m->montant).' encaissés.' : '.'));
    }

    public function retour(Request $request)
    {
        $d = $this->valider($request, false);
        $e = Emballage::findOrFail($d['emballage_id']);
        $client = ! empty($d['client_id']) ? Client::findOrFail($d['client_id']) : null;
        $m = $this->service->retour($e, (int) $d['quantite'], $client, $d['mode'] ?? null, $request->user(), $d['note'] ?? null);

        return redirect()->route('consignes.index')->with('succes', "{$d['quantite']} {$e->nom} rapporté(s)"
            .($m->montant ? ' : rendez '.gnf(-$m->montant).' au client.' : ' : rien à rendre (emballages prêtés).'));
    }

    public function garde(Request $request)
    {
        $d = $this->valider($request, true);
        $e = Emballage::findOrFail($d['emballage_id']);
        $m = $this->service->garde($e, (int) $d['quantite'], Client::findOrFail($d['client_id']), $d['mode'] ?? null, $request->user(), $d['note'] ?? null);

        return redirect()->route('consignes.index')->with('succes', "{$d['quantite']} {$e->nom} gardé(s) ou cassé(s)"
            .($m->montant ? ' : '.gnf($m->montant).' encaissés.' : ' : la consigne déjà versée est gardée.'));
    }

    private function valider(Request $request, bool $clientObligatoire): array
    {
        return $request->validate([
            'emballage_id' => ['required', 'integer'],
            'client_id' => [$clientObligatoire ? 'required' : 'nullable', 'integer'],
            'quantite' => ['required', 'integer', 'min:1', 'max:100000'],
            'mode' => ['nullable', Rule::in(array_keys(config('gestion.modes_paiement')))],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['client_id.required' => 'Choisissez le client.']);
    }
}
