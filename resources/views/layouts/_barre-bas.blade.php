{{-- Téléphone et tablette : barre de navigation fixe en bas (Accueil, Ventes, Vendre, Produits, Menu) --}}
@php
    $onglets = collect([
        ['dashboard', 'grid-1x2', 'Accueil', 'dashboard', $user->aPermission('dashboard.voir')],
        ['ventes.index', 'receipt', 'Ventes', 'ventes.index|ventes.show|credits.*|devis.*|clotures.*', $user->aPermission('ventes.voir')],
        ['ventes.create', 'cart-plus', 'Vendre', 'ventes.create', $user->aPermission('ventes.creer')],
        $user->aPermission('produits.voir')
            ? ['produits.index', 'box-seam', 'Produits', 'produits.*|stock.*|promotions.*', true]
            : ['clients.index', 'people', 'Clients', 'clients.*', $user->aPermission('clients.voir')],
    ])->filter(fn ($o) => $o[4]);
@endphp
<nav class="barre-bas d-lg-none" aria-label="Navigation principale">
    @foreach ($onglets as [$route, $icone, $texte, $motif])
        @php
            $actif = request()->routeIs(...explode('|', $motif));
        @endphp
        <a href="{{ route($route) }}" class="onglet {{ $route === 'ventes.create' ? 'onglet-vendre' : '' }} {{ $actif ? 'actif' : '' }}" @if ($actif) aria-current="page" @endif>
            <i class="bi bi-{{ $icone }}"></i><span>{{ $texte }}</span></a>
    @endforeach
    <button type="button" class="onglet" data-ouvrir-menu aria-label="Ouvrir le menu"><i class="bi bi-list"></i><span>Menu</span>
        @if ($nbAlertes + $nbCommandesEnLigne + $nbLivraisons)<span class="point-alerte" aria-hidden="true"></span>@endif</button>
</nav>
