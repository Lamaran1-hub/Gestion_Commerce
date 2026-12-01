@extends('layouts.app')
@section('titre', 'Réparation '.$r->numero)
@section('contenu')
    <div class="entete-page">
        <div><h1>Réparation {{ $r->numero }} <span class="etat {{ $r->classeStatut() }} align-middle">{{ $r->libelleStatut() }}</span></h1>
            <div class="text-doux">{{ $r->appareil }}{{ $r->numero_serie ? ' — '.$r->numero_serie : '' }} · {{ $r->nomClient() }}
                @if ($r->telephone()) · <a href="tel:{{ $r->telephone() }}">{{ $r->telephone() }}</a>@endif · reçu le {{ $r->created_at->format('d/m/Y') }}</div></div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('reparations.ticket', $r) }}" target="_blank" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>Ticket</a>
            @if ($r->devis)<a href="{{ route('devis.show', $r->devis) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-text me-1"></i>Devis complet</a>@endif
        </div>
    </div>
    @if ($r->statut === 'livre' && $r->devis?->vente)
        <div class="alert alert-success">Livrée et facturée en vente <a href="{{ route('ventes.show', $r->devis->vente) }}" class="alert-link">{{ $r->devis->vente->numero }}</a>.
            @if ($r->garantieJusquau())Garantie jusqu'au {{ $r->garantieJusquau()->format('d/m/Y') }}.@endif</div>
    @elseif ($r->statut === 'annule')
        <div class="alert alert-secondary">Réparation annulée.</div>
    @endif
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="bloc bloc-corps mb-3"><h2 class="h6">Panne signalée</h2><div>{{ $r->panne }}</div>
                @if ($r->notes_diagnostic)<h2 class="h6 mt-3">Diagnostic</h2><div>{{ $r->notes_diagnostic }}</div>@endif</div>

            @if ($r->devis)
                <div class="bloc"><table class="table mb-0">
                    <thead><tr><th>Ligne</th><th class="text-end">Quantité</th><th class="text-end">Prix unitaire</th><th class="text-end">Total</th></tr></thead>
                    <tbody>@foreach ($r->devis->lignes as $l)
                        <tr><td>{{ $l->designation }}</td><td class="text-end">{{ qte($l->quantite) }}</td>
                            <td class="text-end montant">{{ gnf($l->prix_unitaire) }}</td><td class="text-end montant">{{ gnf($l->total) }}</td></tr>
                    @endforeach</tbody>
                    <tfoot>
                        <tr><td colspan="3" class="text-end fw-bold">Total devis</td><td class="text-end fw-bold montant fs-5">{{ gnf($r->devis->total_ttc) }}</td></tr>
                        @if ($r->devis->acompte)
                            <tr><td colspan="3" class="text-end text-success">Acompte versé</td><td class="text-end montant text-success">− {{ gnf($r->devis->acompte) }}</td></tr>
                            <tr><td colspan="3" class="text-end fw-bold">Reste à payer</td><td class="text-end fw-bold montant">{{ gnf($r->devis->resteAPayer()) }}</td></tr>
                        @endif
                    </tfoot>
                </table></div>
            @elseif ($r->enCours())
                @can('ventes.creer')
                    <div class="bloc">
                        <div class="bloc-entete">
                            <div class="input-group" style="max-width:520px">
                                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                                <input id="choix" list="listeProduits" class="form-control" placeholder="Pièce ou main d'œuvre : nom ou code-barres" autocomplete="off">
                                <datalist id="listeProduits">@foreach ($produits as $p)<option value="{{ $p->designation }}{{ $p->code_barre ? ' ['.$p->code_barre.']' : '' }}">@endforeach</datalist>
                            </div>
                            <a href="{{ route('produits.create') }}" class="small" target="_blank">Pièce absente ? Créez-la</a>
                            <div class="form-text w-100 mt-1">Pour la main d'œuvre, créez une fois un produit « Main d'œuvre » avec un stock de départ élevé (ex. 999 999, « Produit en achat » décoché) : son prix se tape librement à chaque réparation.</div>
                        </div>
                        <form method="post" action="{{ route('reparations.devis', $r) }}" id="formDevis">
                            @csrf
                            <div class="table-responsive"><table class="table mb-0">
                                <thead><tr><th>Ligne</th><th style="width:110px">Quantité</th><th style="width:170px">Prix unitaire</th><th class="text-end">Total</th><th></th></tr></thead>
                                <tbody id="lignes"><tr id="vide"><td colspan="5" class="vide">Ajoutez les pièces utilisées et la main d'œuvre pour établir le devis.</td></tr></tbody>
                                <tfoot><tr><td colspan="3" class="text-end fw-bold">Total</td><td class="text-end fw-bold montant" id="total">0 GNF</td><td></td></tr></tfoot>
                            </table></div>
                            <div class="bloc-corps"><button class="btn btn-primary" id="valider" disabled>Établir le devis</button></div>
                        </form>
                    </div>
                @endcan
            @endif
        </div>
        <div class="col-lg-4">
            @can('ventes.creer')
                @if ($r->enCours())
                    <div class="bloc bloc-corps">
                        <h2 class="h6 mb-2">Avancement</h2>
                        <div class="d-flex flex-column gap-2">
                            @if ($r->statut === 'diagnostic')
                                <form method="post" action="{{ route('reparations.statut', $r) }}" data-sans-confirmation>@csrf
                                    <input type="hidden" name="statut" value="en_reparation">
                                    <button class="btn btn-outline-primary w-100"><i class="bi bi-tools me-1"></i>Commencer la réparation</button></form>
                            @elseif ($r->statut === 'en_reparation')
                                <form method="post" action="{{ route('reparations.statut', $r) }}" data-sans-confirmation>@csrf
                                    <input type="hidden" name="statut" value="pret">
                                    <button class="btn btn-success w-100"><i class="bi bi-check2-circle me-1"></i>Marquer prête</button></form>
                            @elseif ($r->statut === 'pret')
                                @php($wa = lien_whatsapp($r->telephone(), app(\App\Services\ReparationService::class)->messagePret($r)))
                                @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-success w-100"><i class="bi bi-whatsapp me-1"></i>Prévenir le client (WhatsApp)</a>@endif
                                <form method="post" action="{{ route('reparations.facturer', $r) }}" class="row g-2"
                                      data-confirmer="Livrer {{ $r->numero }} et encaisser le paiement ? Les pièces sortiront du stock." data-confirmer-titre="Livraison" data-confirmer-bouton="Oui, facturer">
                                    @csrf
                                    <div class="col-12"><label class="form-label small mb-1" for="mode">Paiement</label>
                                        <select name="mode" id="mode" class="form-select">
                                            @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach</select></div>
                                    <div class="col-12"><label class="form-label small mb-1" for="montant_recu">Montant reçu</label>
                                        <input name="montant_recu" id="montant_recu" data-montant inputmode="numeric" class="form-control text-end" placeholder="{{ $r->devis->acompte ? '= reste '.gnf($r->devis->resteAPayer(), false) : '= total' }}"></div>
                                    <div class="col-12 d-grid"><button class="btn btn-primary"><i class="bi bi-box-seam me-1"></i>Livrer et facturer</button></div>
                                </form>
                            @endif
                            @if ($r->devis && $r->devis->statut === 'en_cours' && $r->devis->resteAPayer() > 0)
                                <form method="post" action="{{ route('devis.acompte', $r->devis) }}" class="row g-2 mt-1"
                                      data-confirmer="Encaisser cet acompte sur la réparation {{ $r->numero }} ?" data-confirmer-titre="Acompte" data-confirmer-bouton="Oui, encaisser">
                                    @csrf
                                    <div class="col-12 small text-doux">Acompte</div>
                                    <div class="col-6"><input name="montant" data-montant inputmode="numeric" class="form-control form-control-sm text-end" required placeholder="max {{ gnf($r->devis->resteAPayer(), false) }}"></div>
                                    <div class="col-6"><select name="mode" class="form-select form-select-sm">
                                        @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach</select></div>
                                    <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary">Encaisser</button></div>
                                </form>
                            @endif
                            <form method="post" action="{{ route('reparations.statut', $r) }}" class="mt-2"
                                  data-confirmer="Annuler la réparation {{ $r->numero }} ?{{ $r->devis?->acompte ? ' L\'acompte versé sera remboursé.' : '' }}" data-confirmer-titre="Annuler">@csrf
                                <input type="hidden" name="statut" value="annule">
                                <button class="btn btn-link btn-sm text-danger p-0">Annuler la réparation</button></form>
                        </div>
                    </div>
                @endif
            @endcan
        </div>
    </div>
@endsection
@if ($r->enCours() && ! $r->devis)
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
