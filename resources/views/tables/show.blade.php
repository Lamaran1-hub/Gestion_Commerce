@extends('layouts.app')
@section('titre', 'Table '.$table->nom)
@section('contenu')
    <div class="entete-page">
        <div><h1>{{ $table->nom }} @if ($commande)<span class="etat etat-alerte align-middle">Occupée</span>@else<span class="etat etat-ok align-middle">Libre</span>@endif</h1>
            @if ($table->capacite)<div class="text-doux">{{ $table->capacite }} couverts</div>@endif</div>
        <a href="{{ route('tables.index') }}" class="btn btn-outline-secondary"><i class="bi bi-grid-3x3-gap me-1"></i>Plan de salle</a>
    </div>

    @if ($commande)
        <div class="row g-4">
            <div class="col-lg-8">
                @if ($commande->lignes->isNotEmpty())
                    <div class="bloc mb-3"><table class="table mb-0">
                        <thead><tr><th>Plat / boisson</th><th class="text-end">Quantité</th><th class="text-end">Prix</th><th class="text-end">Total</th><th></th></tr></thead>
                        <tbody>@foreach ($commande->lignes as $l)
                            <tr class="{{ $l->facturee_le ? 'text-doux' : '' }}">
                                <td>{{ $l->designation }}</td><td class="text-end">{{ qte($l->quantite) }}</td>
                                <td class="text-end montant">{{ gnf($l->prix_unitaire) }}</td><td class="text-end montant">{{ gnf($l->total) }}</td>
                                <td>@if ($l->facturee_le)<span class="badge text-bg-light text-doux">Facturé</span>@elseif ($l->envoyee_cuisine_le)<span class="badge text-bg-light">En cuisine</span>@else<span class="badge text-bg-warning">Nouveau</span>@endif</td>
                            </tr>
                        @endforeach</tbody>
                        <tfoot><tr><td colspan="3" class="text-end fw-bold">Total</td><td class="text-end fw-bold montant fs-5">{{ gnf($commande->total()) }}</td><td></td></tr></tfoot>
                    </table></div>
                @endif

                @can('ventes.creer')
                    <div class="bloc">
                        <div class="bloc-entete">
                            <div class="input-group" style="max-width:520px">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input id="choix" list="listeProduits" class="form-control" placeholder="Plat ou boisson : nom ou code-barres" autocomplete="off">
                                <datalist id="listeProduits">@foreach ($produits as $p)<option value="{{ $p->designation }}{{ $p->code_barre ? ' ['.$p->code_barre.']' : '' }}">@endforeach</datalist>
                            </div>
                        </div>
                        <form method="post" action="{{ route('tables.lignes', $commande) }}" id="formLignes">
                            @csrf
                            <div class="table-responsive"><table class="table mb-0">
                                <thead><tr><th>Ligne</th><th style="width:110px">Quantité</th><th style="width:150px">Prix unitaire</th><th class="text-end">Total</th><th></th></tr></thead>
                                <tbody id="lignes"><tr id="vide"><td colspan="5" class="vide">Ajoutez des plats ou des boissons à la commande.</td></tr></tbody>
                                <tfoot><tr><td colspan="3" class="text-end fw-bold">Total</td><td class="text-end fw-bold montant" id="total">0 GNF</td><td></td></tr></tfoot>
                            </table></div>
                            <div class="bloc-corps"><button class="btn btn-primary" id="valider" disabled>Ajouter à la commande</button></div>
                        </form>
                    </div>
                @endcan
            </div>
            <div class="col-lg-4">
                @can('ventes.creer')
                    @if ($commande->lignes()->whereNull('envoyee_cuisine_le')->exists())
                        <form method="post" action="{{ route('tables.ticket-cuisine', $commande) }}" target="_blank" class="mb-3" data-sans-confirmation>@csrf
                            <button class="btn btn-warning w-100"><i class="bi bi-printer me-1"></i>Imprimer le ticket cuisine</button></form>
                    @endif
                    @if ($commande->resteAFacturer() > 0)
                        <form method="post" action="{{ route('tables.facturer', $commande) }}" class="bloc bloc-corps row g-2"
                              data-confirmer="Encaisser cette addition ?" data-confirmer-titre="Addition" data-confirmer-bouton="Oui, encaisser">
                            @csrf
                            <div class="col-12"><h2 class="h6 mb-1">Addition</h2>
                                <div class="small text-doux mb-1">Décochez les lignes déjà réglées par un autre convive (addition partagée).</div></div>
                            @foreach ($commande->lignes->whereNull('facturee_le') as $l)
                                <div class="col-12 form-check"><input type="checkbox" class="form-check-input ligne-facturer" name="ligne_ids[]" value="{{ $l->id }}" data-montant="{{ $l->total }}" id="l{{ $l->id }}" checked>
                                    <label class="form-check-label d-flex justify-content-between" for="l{{ $l->id }}"><span>{{ qte($l->quantite) }} {{ $l->designation }}</span><span class="montant">{{ gnf($l->total) }}</span></label></div>
                            @endforeach
                            <div class="col-12 d-flex justify-content-between fw-bold border-top pt-2"><span>Total sélectionné</span><span class="montant" id="totalSelection">{{ gnf($commande->resteAFacturer()) }}</span></div>
                            <div class="col-6"><label class="form-label small mb-1" for="mode">Paiement</label>
                                <select name="mode" id="mode" class="form-select">
                                    @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach</select></div>
                            <div class="col-6"><label class="form-label small mb-1" for="montant_recu">Montant reçu</label>
                                <input name="montant_recu" id="montant_recu" data-montant inputmode="numeric" class="form-control text-end" placeholder="= total"></div>
                            <div class="col-12"><label class="form-label small mb-1" for="diviser">Diviser en parts égales (facultatif)</label>
                                <input type="number" id="diviser" min="2" max="20" class="form-control form-control-sm" placeholder="Ex. 3 personnes">
                                <div class="form-text" id="parEgale"></div></div>
                            <div class="col-12 d-grid"><button class="btn btn-primary"><i class="bi bi-cash-coin me-1"></i>Encaisser l'addition</button></div>
                        </form>
                    @endif
                    @if ($commande->lignes->isEmpty())
                        <form method="post" action="{{ route('tables.annuler', $commande) }}" data-confirmer="Libérer la table {{ $table->nom }} ?">@csrf
                            <button class="btn btn-link btn-sm text-danger p-0">Libérer la table (rien n'a été commandé)</button></form>
                    @endif
                @endcan
            </div>
        </div>
    @else
        <div class="vide"><i class="bi bi-grid-3x3-gap"></i>Cette table est libre.</div>
    @endif
@endsection
@if ($commande)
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

    document.getElementById('choix')?.addEventListener('change', (e) => {
        const v = e.target.value.trim().toLowerCase();
        const p = produits.find(p => (p.designation + (p.code_barre ? ` [${p.code_barre}]` : '')).toLowerCase() === v) || produits.find(p => p.designation.toLowerCase() === v);
        if (p) { ajouter(p); e.target.value = ''; }
    });
    document.getElementById('choix')?.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); e.target.dispatchEvent(new Event('change')); } });
    tbody.addEventListener('input', calculer);
    tbody.addEventListener('click', (e) => { if (e.target.closest('.retirer')) { e.target.closest('tr').remove(); calculer(); } });
})();

// Addition : total de la sélection, et calcul « diviser en parts égales »
(() => {
    const cases = document.querySelectorAll('.ligne-facturer');
    if (!cases.length) return;
    const maj = () => {
        const total = [...cases].filter(c => c.checked).reduce((s, c) => s + Number(c.dataset.montant), 0);
        document.getElementById('totalSelection').textContent = gnf(total);
        const n = parseInt(document.getElementById('diviser').value, 10);
        document.getElementById('parEgale').textContent = n > 1 ? `${gnf(Math.ceil(total / n))} par personne (${n} parts)` : '';
    };
    cases.forEach(c => c.addEventListener('change', maj));
    document.getElementById('diviser').addEventListener('input', maj);
})();
</script>
@endpush
@endif
