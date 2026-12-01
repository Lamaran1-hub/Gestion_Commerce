@extends('layouts.app')
@section('titre', 'Commande '.$c->numero)
@section('contenu')
    <div class="entete-page">
        <div><h1>Commande {{ $c->numero }} <span class="etat {{ $c->classeStatut() }} align-middle">{{ $c->libelleStatut() }}</span></h1>
            <div class="text-doux">{{ $c->nomClient() }}@if ($c->telephone()) · <a href="tel:{{ $c->telephone() }}">{{ $c->telephone() }}</a>@endif · reçue le {{ $c->created_at->format('d/m/Y') }}</div></div>
        @if ($c->devis)<a href="{{ route('devis.show', $c->devis) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-text me-1"></i>Devis complet</a>@endif
    </div>
    @if ($c->statut === 'livree' && $c->devis?->vente)
        <div class="alert alert-success">Livrée et facturée en vente <a href="{{ route('ventes.show', $c->devis->vente) }}" class="alert-link">{{ $c->devis->vente->numero }}</a>.
            Programmez la livraison depuis cette vente si besoin.</div>
    @elseif ($c->statut === 'annulee')
        <div class="alert alert-secondary">Commande annulée.</div>
    @endif
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="bloc bloc-corps mb-3"><h2 class="h6">Nature du travail</h2><div>{{ $c->description }}</div>
                @if ($c->quantite)<div class="small text-doux mt-1">Quantité : {{ $c->quantite }}</div>@endif</div>

            @if ($c->devis)
                <div class="bloc mb-3"><table class="table mb-0">
                    <thead><tr><th>Ligne</th><th class="text-end">Quantité</th><th class="text-end">Prix unitaire</th><th class="text-end">Total</th></tr></thead>
                    <tbody>@foreach ($c->devis->lignes as $l)
                        <tr><td>{{ $l->designation }}</td><td class="text-end">{{ qte($l->quantite) }}</td>
                            <td class="text-end montant">{{ gnf($l->prix_unitaire) }}</td><td class="text-end montant">{{ gnf($l->total) }}</td></tr>
                    @endforeach</tbody>
                    <tfoot>
                        <tr><td colspan="3" class="text-end fw-bold">Total devis</td><td class="text-end fw-bold montant fs-5">{{ gnf($c->devis->total_ttc) }}</td></tr>
                        @if ($c->devis->acompte)
                            <tr><td colspan="3" class="text-end text-success">Acompte versé</td><td class="text-end montant text-success">− {{ gnf($c->devis->acompte) }}</td></tr>
                            <tr><td colspan="3" class="text-end fw-bold">Reste à payer</td><td class="text-end fw-bold montant">{{ gnf($c->devis->resteAPayer()) }}</td></tr>
                        @endif
                    </tfoot>
                </table></div>
            @elseif ($c->enCours())
                @can('ventes.creer')
                    <div class="bloc">
                        <div class="bloc-entete">
                            <div class="input-group" style="max-width:520px">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input id="choix" list="listeProduits" class="form-control" placeholder="Produit ou prestation : nom ou code-barres" autocomplete="off">
                                <datalist id="listeProduits">@foreach ($produits as $p)<option value="{{ $p->designation }}{{ $p->code_barre ? ' ['.$p->code_barre.']' : '' }}">@endforeach</datalist>
                            </div>
                        </div>
                        <form method="post" action="{{ route('imprimerie.devis', $c) }}" id="formDevis">
                            @csrf
                            <div class="table-responsive"><table class="table mb-0">
                                <thead><tr><th>Ligne</th><th style="width:110px">Quantité</th><th style="width:170px">Prix unitaire</th><th class="text-end">Total</th><th></th></tr></thead>
                                <tbody id="lignes"><tr id="vide"><td colspan="5" class="vide">Ajoutez les lignes du devis.</td></tr></tbody>
                                <tfoot><tr><td colspan="3" class="text-end fw-bold">Total</td><td class="text-end fw-bold montant" id="total">0 GNF</td><td></td></tr></tfoot>
                            </table></div>
                            <div class="bloc-corps"><button class="btn btn-primary" id="valider" disabled>Établir le devis</button></div>
                        </form>
                    </div>
                @endcan
            @endif

            @if ($c->devis && $c->statut !== 'recue')
                <div class="bloc mt-3">
                    <div class="bloc-entete"><h2 class="mb-0"><i class="bi bi-file-earmark-check me-1"></i>Bon à tirer (BAT)</h2></div>
                    <div class="bloc-corps">
                        @if ($c->bat_fichier)<a href="{{ route('imprimerie.bat', $c) }}" target="_blank" class="btn btn-sm btn-outline-primary mb-2"><i class="bi bi-image me-1"></i>Voir le fichier BAT</a><br>@endif
                        @if ($c->statut === 'devis')
                            @can('ventes.creer')
                                <form method="post" action="{{ route('imprimerie.bat.envoyer', $c) }}" enctype="multipart/form-data" class="row g-2" data-sans-confirmation>
                                    @csrf
                                    <div class="col-md-8"><input type="file" name="fichier" accept="image/*,.pdf" class="form-control form-control-sm"></div>
                                    <div class="col-md-4 d-grid"><button class="btn btn-sm btn-primary">Envoyer le BAT au client</button></div>
                                </form>
                            @endcan
                        @elseif ($c->statut === 'bat_envoye')
                            <div class="small text-doux mb-2">Envoyé le {{ $c->bat_envoye_le->format('d/m/Y H:i') }}. En attente de la réponse du client.</div>
                            @can('ventes.creer')
                                <div class="row g-2">
                                    <div class="col-12"><input form="formBatNote" name="note" class="form-control form-control-sm" placeholder="Note (facultatif)"></div>
                                    <div class="col-6 d-grid"><form method="post" action="{{ route('imprimerie.bat.valider', $c) }}" id="formBatNote" data-sans-confirmation>@csrf<input type="hidden" name="valide" value="1">
                                        <button class="btn btn-sm btn-success w-100"><i class="bi bi-check-lg me-1"></i>Le client valide</button></form></div>
                                    <div class="col-6 d-grid"><button form="formBatRefus" class="btn btn-sm btn-outline-danger w-100">Le client refuse</button></div>
                                </div>
                                <form method="post" action="{{ route('imprimerie.bat.valider', $c) }}" id="formBatRefus" data-confirmer="Le client refuse le BAT ? Le devis repasse en modification.">@csrf<input type="hidden" name="valide" value="0"></form>
                            @endcan
                        @else
                            <div class="small text-success"><i class="bi bi-check-circle me-1"></i>Validé par le client le {{ $c->bat_valide_le->format('d/m/Y H:i') }}.</div>
                            @if ($c->bat_note)<div class="small text-doux">{{ $c->bat_note }}</div>@endif
                        @endif
                    </div>
                </div>
            @endif
        </div>
        <div class="col-lg-4">
            @can('ventes.creer')
                @if ($c->enCours())
                    <div class="bloc bloc-corps">
                        <h2 class="h6 mb-2">Avancement</h2>
                        <div class="d-flex flex-column gap-2">
                            @if ($c->statut === 'bat_valide')
                                <form method="post" action="{{ route('imprimerie.statut', $c) }}" data-sans-confirmation>@csrf<input type="hidden" name="statut" value="en_impression">
                                    <button class="btn btn-outline-primary w-100"><i class="bi bi-printer-fill me-1"></i>Commencer l'impression</button></form>
                            @elseif ($c->statut === 'en_impression')
                                <form method="post" action="{{ route('imprimerie.statut', $c) }}" data-sans-confirmation>@csrf<input type="hidden" name="statut" value="prete">
                                    <button class="btn btn-success w-100"><i class="bi bi-check2-circle me-1"></i>Marquer prête</button></form>
                            @elseif ($c->statut === 'prete')
                                <form method="post" action="{{ route('imprimerie.facturer', $c) }}" class="row g-2"
                                      data-confirmer="Facturer et livrer {{ $c->numero }} ?" data-confirmer-titre="Facturation" data-confirmer-bouton="Oui, facturer">
                                    @csrf
                                    <div class="col-12"><label class="form-label small mb-1" for="mode">Paiement</label>
                                        <select name="mode" id="mode" class="form-select">
                                            @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach</select></div>
                                    <div class="col-12"><label class="form-label small mb-1" for="montant_recu">Montant reçu</label>
                                        <input name="montant_recu" id="montant_recu" data-montant inputmode="numeric" class="form-control text-end" placeholder="{{ $c->devis->acompte ? '= reste '.gnf($c->devis->resteAPayer(), false) : '= total' }}"></div>
                                    <div class="col-12 d-grid"><button class="btn btn-primary"><i class="bi bi-box-seam me-1"></i>Facturer et livrer</button></div>
                                </form>
                            @endif
                            @if ($c->devis && $c->devis->statut === 'en_cours' && $c->devis->resteAPayer() > 0)
                                <form method="post" action="{{ route('devis.acompte', $c->devis) }}" class="row g-2 mt-1"
                                      data-confirmer="Encaisser cet acompte sur {{ $c->numero }} ?" data-confirmer-titre="Acompte" data-confirmer-bouton="Oui, encaisser">
                                    @csrf
                                    <div class="col-12 small text-doux">Acompte</div>
                                    <div class="col-6"><input name="montant" data-montant inputmode="numeric" class="form-control form-control-sm text-end" required placeholder="max {{ gnf($c->devis->resteAPayer(), false) }}"></div>
                                    <div class="col-6"><select name="mode" class="form-select form-select-sm">
                                        @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach</select></div>
                                    <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary">Encaisser</button></div>
                                </form>
                            @endif
                            <form method="post" action="{{ route('imprimerie.statut', $c) }}" class="mt-2"
                                  data-confirmer="Annuler la commande {{ $c->numero }} ?{{ $c->devis?->acompte ? ' L\'acompte versé sera remboursé.' : '' }}" data-confirmer-titre="Annuler">@csrf
                                <input type="hidden" name="statut" value="annulee">
                                <button class="btn btn-link btn-sm text-danger p-0">Annuler la commande</button></form>
                        </div>
                    </div>
                @endif
            @endcan
        </div>
    </div>
@endsection
@if ($c->enCours() && ! $c->devis)
@push('scripts')
<script>
(() => {
    const produits = @json($produits);
    const tbody = document.getElementById('lignes');
    let n = 0;

    function ajouter(p) {
        if (tbody.querySelector(`[data-produit="${p.id}"]`)) return tbody.querySelector(`[data-produit="${p.id}"] .q`).focus();
        document.getElementById('vide')?.remove();
        const i = n++;
        tbody.insertAdjacentHTML('beforeend', `
          <tr data-produit="${p.id}">
            <td class="fw-semibold">${p.designation}<input type="hidden" name="lignes[${i}][produit_id]" value="${p.id}"></td>
            <td><input type="number" step="0.01" min="0.01" name="lignes[${i}][quantite]" value="1" class="form-control form-control-sm text-end q" required aria-label="Quantité"></td>
            <td><input name="lignes[${i}][prix_unitaire]" data-montant value="${p.prix_vente}" class="form-control form-control-sm text-end pu" inputmode="numeric" aria-label="Prix unitaire"></td>
            <td class="text-end montant ligne-total">0 GNF</td>
            <td><button type="button" class="btn btn-sm btn-link text-danger retirer" aria-label="Retirer">✕</button></td>
          </tr>`);
        tbody.querySelectorAll('[data-montant]').forEach(el => el.dispatchEvent(new Event('input', { bubbles: true })));
        tbody.querySelector(`[data-produit="${p.id}"] .q`).focus();
        calculer();
    }

    function calculer() {
        let total = 0;
        tbody.querySelectorAll('tr[data-produit]').forEach(tr => {
            const q = parseFloat(tr.querySelector('.q').value) || 0;
            const t = Math.round(q * nombre(tr.querySelector('.pu').value));
            tr.querySelector('.ligne-total').textContent = gnf(t);
            total += t;
        });
        document.getElementById('total').textContent = gnf(total);
        document.getElementById('valider').disabled = !tbody.querySelector('tr[data-produit]');
    }

    document.getElementById('choix').addEventListener('change', (e) => {
        const v = e.target.value.trim().toLowerCase();
        const p = produits.find(p => (p.designation + (p.code_barre ? ` [${p.code_barre}]` : '')).toLowerCase() === v) || produits.find(p => p.designation.toLowerCase() === v);
        if (p) { ajouter(p); e.target.value = ''; }
    });
    document.getElementById('choix').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); e.target.dispatchEvent(new Event('change')); } });
    tbody.addEventListener('input', calculer);
    tbody.addEventListener('click', (e) => { if (e.target.closest('.retirer')) { e.target.closest('tr').remove(); calculer(); } });
})();
</script>
@endpush
@endif
