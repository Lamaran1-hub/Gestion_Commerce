@extends('layouts.app')
@section('titre', 'Produits')
@section('contenu')
    @php
        $lienTri = fn ($col) => route('produits.index', array_merge(request()->except('page'), ['tri' => $col, 'dir' => ($triCourant === $col && $direction === 'asc') ? 'desc' : 'asc']));
        $iconeTri = fn ($col) => $triCourant === $col ? ($direction === 'asc' ? 'bi-sort-alpha-down' : 'bi-sort-alpha-up') : 'bi-arrow-down-up text-doux';
        $colonne = fn ($cle) => in_array($cle, $colonnesVisibles, true);
    @endphp
    <div class="entete-page">
        <div>
            <h1>Produits</h1>
            <div class="text-doux">{{ $produits->total() }} produit(s){{ $nbKits ? ' dont '.$nbKits.' kit(s)' : '' }}
                @if ($voirAchat) · valeur du stock <strong class="montant">{{ gnf($valeurStock) }}</strong>@endif
                @if ($nbAlertes) · <a href="{{ route('produits.index', ['etat_stock' => 'bas']) }}" class="text-warning-emphasis">{{ $nbAlertes }} à réapprovisionner</a>@endif
                @if ($nbMargesFaibles) · <a href="{{ route('produits.index', ['marge' => 1]) }}" class="text-danger">{{ $nbMargesFaibles }} à marge faible</a>@endif</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <div class="dropdown">
                <button class="btn btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download me-1"></i>Exporter</button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('produits.export', ['excel'] + request()->query()) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a></li>
                    <li><a class="dropdown-item" href="{{ route('produits.export', ['pdf'] + request()->query()) }}"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a></li>
                    <li><a class="dropdown-item" href="{{ route('produits.export', ['csv'] + request()->query()) }}"><i class="bi bi-filetype-csv me-1"></i>CSV</a></li>
                </ul>
            </div>
            @can('produits.gerer')
                <a href="{{ route('categories.index') }}" class="btn btn-outline-primary"><i class="bi bi-tags me-1"></i>Catégories</a>
                @if (fonction('import_catalogue'))<a href="{{ route('produits.import') }}" class="btn btn-outline-primary"><i class="bi bi-upload me-1"></i>Importer</a>@endif
                @if (fonction('etiquettes'))<a href="{{ route('produits.etiquettes') }}" class="btn btn-outline-primary"><i class="bi bi-upc-scan me-1"></i>Étiquettes</a>@endif
                <a href="{{ route('produits.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouveau produit</a>
            @endcan
        </div>
    </div>

    <form class="bloc bloc-corps row g-2 align-items-end mb-3" method="get">
        <div class="col-6 col-md-2"><label class="form-label small text-doux mb-1" for="q">Recherche</label>
            <input name="q" id="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Désignation ou code-barres"></div>
        <div class="col-6 col-md-1"><label class="form-label small text-doux mb-1" for="ref">Réf.</label>
            <input name="ref" id="ref" value="{{ request('ref') }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-2"><label class="form-label small text-doux mb-1" for="libelle">Libellé</label>
            <input name="libelle" id="libelle" value="{{ request('libelle') }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-2"><label class="form-label small text-doux mb-1" for="code">Code-barre</label>
            <input name="code" id="code" value="{{ request('code') }}" class="form-control form-control-sm"></div>
        <div class="col-6 col-md-2"><label class="form-label small text-doux mb-1" for="categorie_id">Catégorie</label>
            <select name="categorie_id" id="categorie_id" class="form-select form-select-sm"><option value="">Toutes</option>
                @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('categorie_id') == $c->id)>{{ $c->nom }}</option>@endforeach</select></div>
        <div class="col-6 col-md-1"><label class="form-label small text-doux mb-1" for="etat_vente">Vente</label>
            <select name="etat_vente" id="etat_vente" class="form-select form-select-sm"><option value="">Tous</option>
                <option value="1" @selected(request('etat_vente') === '1')>En vente</option>
                <option value="0" @selected(request('etat_vente') === '0')>Hors vente</option></select></div>
        <div class="col-6 col-md-1"><label class="form-label small text-doux mb-1" for="etat_achat">Achat</label>
            <select name="etat_achat" id="etat_achat" class="form-select form-select-sm"><option value="">Tous</option>
                <option value="1" @selected(request('etat_achat') === '1')>En achat</option>
                <option value="0" @selected(request('etat_achat') === '0')>Hors achat</option></select></div>
        <div class="col-6 col-md-2"><label class="form-label small text-doux mb-1" for="etat_stock">Stock</label>
            <select name="etat_stock" id="etat_stock" class="form-select form-select-sm"><option value="">Tous</option>
                <option value="bas" @selected(request('etat_stock') === 'bas')>Sous le seuil</option>
                <option value="rupture" @selected(request('etat_stock') === 'rupture')>En rupture</option></select></div>
        <div class="col-md-auto"><button class="btn btn-sm btn-primary">Filtrer</button> <a href="{{ route('produits.index') }}" class="btn btn-sm btn-light">Effacer</a></div>
    </form>

    <div class="d-flex justify-content-end mb-2">
        <div class="dropdown">
            <button class="btn btn-sm btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><i class="bi bi-layout-three-columns me-1"></i>Affichage</button>
            <form method="post" action="{{ route('produits.preferences') }}" class="dropdown-menu dropdown-menu-end p-3" style="min-width:260px">
                @csrf
                <div class="mb-2"><label class="form-label small fw-semibold" for="par_page">Lignes par page</label>
                    <select name="par_page" id="par_page" class="form-select form-select-sm">
                        @foreach ($parPageOptions as $n)<option value="{{ $n }}" @selected($parPage === $n)>{{ $n }}</option>@endforeach</select></div>
                <div class="mb-2"><div class="small fw-semibold mb-1">Colonnes affichées</div>
                    @foreach ($colonnesOptionnelles as $cle => $libelle)
                        <div class="form-check"><input type="checkbox" name="colonnes[]" value="{{ $cle }}" id="col_{{ $cle }}" class="form-check-input" @checked($colonne($cle))>
                            <label class="form-check-label small" for="col_{{ $cle }}">{{ $libelle }}</label></div>
                    @endforeach
                </div>
                <button class="btn btn-sm btn-primary w-100">Appliquer et mémoriser</button>
            </form>
        </div>
    </div>

    @can('produits.gerer')
        <form method="post" action="{{ route('produits.actions-groupees') }}" id="formActionsGroupees" data-sans-blocage>@csrf</form>
        <form method="get" action="{{ route('produits.etiquettes') }}" id="formEtiquettes" target="_blank" data-sans-confirmation></form>
    @endcan
    <div class="bloc">
        <div class="table-responsive">
            <table class="table table-hover">
                <thead><tr>
                    @can('produits.gerer')<th style="width:2rem"><input type="checkbox" class="form-check-input" id="toutCocher" aria-label="Tout cocher"></th>@endcan
                    <th></th>
                    <th><a href="{{ $lienTri('ref') }}" class="text-reset text-decoration-none">Réf. <i class="bi {{ $iconeTri('ref') }} small"></i></a></th>
                    <th><a href="{{ $lienTri('designation') }}" class="text-reset text-decoration-none">Désignation <i class="bi {{ $iconeTri('designation') }} small"></i></a></th>
                    @if ($colonne('code_barre'))<th><a href="{{ $lienTri('code_barre') }}" class="text-reset text-decoration-none">Code-barre <i class="bi {{ $iconeTri('code_barre') }} small"></i></a></th>@endif
                    @if ($colonne('categorie'))<th><a href="{{ $lienTri('categorie') }}" class="text-reset text-decoration-none">Catégorie <i class="bi {{ $iconeTri('categorie') }} small"></i></a></th>@endif
                    @if ($voirAchat && $colonne('prix_achat'))<th class="text-end"><a href="{{ $lienTri('prix_achat') }}" class="text-reset text-decoration-none">Prix d'achat <i class="bi {{ $iconeTri('prix_achat') }} small"></i></a></th>@endif
                    <th class="text-end"><a href="{{ $lienTri('prix_vente') }}" class="text-reset text-decoration-none">Prix de vente <i class="bi {{ $iconeTri('prix_vente') }} small"></i></a></th>
                    @if ($colonne('seuil_alerte'))<th class="text-end"><a href="{{ $lienTri('seuil_alerte') }}" class="text-reset text-decoration-none">Seuil alerte <i class="bi {{ $iconeTri('seuil_alerte') }} small"></i></a></th>@endif
                    <th class="text-end"><a href="{{ $lienTri('stock') }}" class="text-reset text-decoration-none">Stock <i class="bi {{ $iconeTri('stock') }} small"></i></a></th>
                    <th>État (vente)</th>
                    @if ($colonne('achat_actif'))<th>État (achat)</th>@endif
                    <th></th></tr></thead>
                <tbody>
                @forelse ($produits as $p)
                    <tr class="{{ $p->actif ? '' : 'opacity-50' }}">
                        @can('produits.gerer')<td><input type="checkbox" class="form-check-input coche-produit" name="produits[]" value="{{ $p->id }}" form="formActionsGroupees" aria-label="Sélectionner {{ $p->designation }}"></td>@endcan
                        <td style="width:52px">@if ($p->imageUrl())<img src="{{ $p->imageUrl() }}" alt="" class="vignette" width="40" height="40" loading="lazy" decoding="async">@else<div class="vignette d-grid" style="place-items:center"><i class="bi bi-box text-doux"></i></div>@endif</td>
                        <td class="text-doux small">{{ $p->id }}</td>
                        <td><a href="{{ route('produits.show', $p) }}" class="fw-semibold text-reset">{{ $p->designation }}</a>
                            @unless ($colonne('code_barre'))<div class="small text-doux">{{ $p->code_barre ?: 'Sans code-barres' }}{{ $p->fournisseur ? ' · '.$p->fournisseur->nom : '' }}</div>@endunless</td>
                        @if ($colonne('code_barre'))<td class="small">{{ $p->code_barre ?: '—' }}</td>@endif
                        @if ($colonne('categorie'))<td>{{ $p->categorie?->nom ?? '—' }}</td>@endif
                        @if ($voirAchat && $colonne('prix_achat'))<td class="text-end montant text-doux">{{ gnf($p->prix_achat) }}</td>@endif
                        <td class="text-end montant fw-semibold">{{ gnf($p->prix_vente) }}</td>
                        @if ($colonne('seuil_alerte'))<td class="text-end">{{ qte($p->seuil_alerte) }}</td>@endif
                        <td class="text-end">
                            <span class="etat etat-{{ $p->etatStock() }}">{{ qte($p->stock) }} {{ $p->unite }}</span>
                            @if ($autres = $stockReseau[$p->id] ?? null)
                                <div class="small text-doux" title="Stock dans les autres boutiques du réseau : {{ $autres }}"><i class="bi bi-shop"></i> réseau</div>
                            @endif
                        </td>
                        <td><span class="etat {{ $p->actif ? 'etat-ok' : 'etat-neutre' }}">{{ $p->actif ? 'En vente' : 'Hors vente' }}</span></td>
                        @if ($colonne('achat_actif'))<td><span class="etat {{ $p->achat_actif ? 'etat-ok' : 'etat-neutre' }}">{{ $p->achat_actif ? 'En achat' : 'Hors achat' }}</span></td>@endif
                        <td class="text-end text-nowrap">
                            @can('approvisionnements.gerer')<a href="{{ route('approvisionnements.create', ['produit_id' => $p->id]) }}" class="btn btn-sm btn-light" title="Approvisionner"><i class="bi bi-truck"></i></a>@endcan
                            @can('produits.gerer')<a href="{{ route('produits.edit', $p) }}" class="btn btn-sm btn-light" title="Modifier"><i class="bi bi-pencil"></i></a>@endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="vide"><i class="bi bi-box-seam"></i>Aucun produit.
                        @can('produits.gerer') <a href="{{ route('produits.create') }}">Ajouter le premier produit</a>@endcan</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @can('produits.gerer')
            <div class="bloc-corps border-top flex-wrap align-items-center gap-2 barre-actions-groupees bg-white" id="barreActions" style="display:none">
                <span class="small fw-semibold" id="nbSelection"></span>
                <select class="form-select form-select-sm" style="width:auto" id="actionGroupee" form="formActionsGroupees" name="action" aria-label="Action groupée">
                    <option value="vente">Mettre en vente</option>
                    <option value="hors_vente">Mettre hors vente</option>
                    <option value="categorie">Changer de catégorie</option>
                    <option value="prix">Ajuster le prix de vente (±%)</option>
                    @if (fonction('etiquettes'))<option value="etiquettes">Imprimer les étiquettes</option>@endif
                    <option value="archiver">Archiver</option>
                </select>
                <select class="form-select form-select-sm d-none" style="width:auto" id="choixCategorie" form="formActionsGroupees" name="categorie_id" aria-label="Nouvelle catégorie">
                    <option value="">Choisir une catégorie…</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
                </select>
                <div class="input-group input-group-sm d-none" style="width:140px" id="choixPourcentage">
                    <input type="number" step="0.1" class="form-control" form="formActionsGroupees" name="pourcentage" placeholder="Ex. : 5 ou -10" aria-label="Pourcentage">
                    <span class="input-group-text">%</span>
                </div>
                <button type="button" class="btn btn-sm btn-primary" id="appliquerAction">Appliquer</button>
            </div>
        @endcan
    </div>
    <div class="mt-3">{{ $produits->links() }}</div>
@endsection
@push('scripts')
<script>
(() => {
    const coches = [...document.querySelectorAll('.coche-produit')];
    const barre = document.getElementById('barreActions');
    if (!barre) return;
    const nb = document.getElementById('nbSelection');
    const maj = () => {
        const n = coches.filter(c => c.checked).length;
        barre.style.display = n ? 'flex' : 'none';
        nb.textContent = n + ' sélectionné(s)';
    };
    coches.forEach(c => c.addEventListener('change', maj));
    document.getElementById('toutCocher')?.addEventListener('change', (e) => { coches.forEach(c => { c.checked = e.target.checked; }); maj(); });

    const action = document.getElementById('actionGroupee');
    const choixCategorie = document.getElementById('choixCategorie');
    const choixPourcentage = document.getElementById('choixPourcentage');
    const formActions = document.getElementById('formActionsGroupees');
    const majAction = () => {
        choixCategorie.classList.toggle('d-none', action.value !== 'categorie');
        choixPourcentage.classList.toggle('d-none', action.value !== 'prix');
        const messages = {
            hors_vente: 'Mettre les produits sélectionnés hors vente ?',
            archiver: 'Archiver les produits sélectionnés ? Ils n\'apparaîtront plus à la caisse, mais restent dans l\'historique des ventes.',
        };
        if (messages[action.value]) formActions.dataset.confirmer = messages[action.value]; else delete formActions.dataset.confirmer;
    };
    action.addEventListener('change', majAction);
    majAction();

    document.getElementById('appliquerAction')?.addEventListener('click', () => {
        if (!coches.some(c => c.checked)) return;
        if (action.value === 'etiquettes') {
            const form = document.getElementById('formEtiquettes');
            form.querySelectorAll('input[name="ids[]"]').forEach((i) => i.remove());
            coches.filter((c) => c.checked).forEach((c) => {
                const i = document.createElement('input');
                i.type = 'hidden'; i.name = 'ids[]'; i.value = c.value;
                form.appendChild(i);
            });
            form.requestSubmit();
            return;
        }
        formActions.requestSubmit();
    });
})();
</script>
@endpush
