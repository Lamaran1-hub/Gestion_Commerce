{{-- Emballages consignés de la vente : échange de vides, consigne payée ou prêt --}}
@php
    $consignesSvc = app(\App\Services\Consignes::class);
    $aRegler = $consignesSvc->aRegler($vente);
@endphp
@if ($aRegler->isNotEmpty())
    @php
        $mouvementsConsigne = \App\Models\MouvementEmballage::with('emballage:id,nom')->where('vente_id', $vente->id)->orderBy('id')->get();
        $resteConsigne = $vente->statut === 'validee' ? $aRegler->sum('reste') : 0;
        $peutRegler = $resteConsigne > 0 && auth()->user()->can('ventes.creer');
    @endphp
    <div class="bloc mt-3" id="consignes">
        <div class="bloc-entete"><h2 class="mb-0"><i class="bi bi-recycle me-1"></i>Emballages consignés</h2>
            @if ($resteConsigne)<span class="etat etat-alerte" id="consignesARegler">{{ $resteConsigne }} à régler</span>@endif</div>
        <div class="bloc-corps">
            @foreach ($aRegler as $r)
                @php
                    $e = $r['emballage'];
                @endphp
                <div class="py-2 border-bottom">
                    <div class="d-flex justify-content-between gap-2"><strong>{{ $e->nom }}</strong>
                        <span class="small text-doux text-nowrap">{{ $r['vendus'] }} vendu(s) · consigne {{ gnf($e->consigne) }}</span></div>
                    @if ($r['reste'] && $peutRegler)
                        <form method="post" action="{{ route('consignes.vente', $vente) }}" class="row g-2 align-items-end mt-1 form-consigne" data-sans-confirmation>
                            @csrf
                            <input type="hidden" name="emballage_id" value="{{ $e->id }}">
                            <div class="col-4 col-sm-2"><label class="form-label small mb-1" for="consigne_qte_{{ $e->id }}">Nombre</label>
                                <input type="number" min="1" max="{{ $r['reste'] }}" name="quantite" id="consigne_qte_{{ $e->id }}" value="{{ $r['reste'] }}" class="form-control text-end" required></div>
                            <div class="col-8 col-sm-5"><label class="form-label small mb-1" for="consigne_choix_{{ $e->id }}">Règlement</label>
                                <select name="choix" id="consigne_choix_{{ $e->id }}" class="form-select" required>
                                    <option value="echange">Vides rapportés (échange)</option>
                                    <option value="consigne">Consigne payée ({{ gnf($e->consigne, false) }} / u.)</option>
                                    @if ($vente->client_id)<option value="pret">Prêt (le client les doit)</option>@endif
                                </select></div>
                            <div class="col-7 col-sm-3"><label class="form-label small mb-1" for="consigne_mode_{{ $e->id }}">Consigne payée en</label>
                                <select name="mode" id="consigne_mode_{{ $e->id }}" class="form-select">
                                    @foreach (config('gestion.modes_paiement') as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                                </select></div>
                            <div class="col-5 col-sm-2"><button class="btn btn-primary w-100">Valider</button></div>
                        </form>
                    @endif
                </div>
            @endforeach
            @foreach ($mouvementsConsigne as $m)
                <div class="d-flex justify-content-between gap-2 py-1 small">
                    <span>{{ abs($m->quantite) }} {{ $m->emballage?->nom }} — {{ $m->libelle() }}</span>
                    @if ($m->montant)<strong class="montant text-nowrap">{{ $m->montant > 0 ? '+ ' : '− ' }}{{ gnf(abs($m->montant)) }}</strong>@endif
                </div>
            @endforeach
            @if ($peutRegler)<div class="form-text">La consigne n'est pas une vente : elle entre dans la caisse et sera rendue au retour des vides.@unless ($vente->client_id) Le prêt d'emballage n'est possible qu'à un client enregistré.@endunless</div>@endif
        </div>
    </div>
@endif
