@php
    // Identité affichée : boutique connectée, ou dernière boutique utilisée sur cet appareil
    $marque ??= boutique_affichee();
    $logoOnglet = $marque?->logoUrl() ?? logo_plateforme();
    // Thème clair (par défaut, lisible en plein soleil) ou sombre (choisi explicitement par l'utilisateur dans son profil)
    $themePage ??= (isset($user) && $user) ? ($user->preference('apparence', [])['theme'] ?? 'clair') : 'clair';
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ $marque?->couleur ?? '#1F6F54' }}">
{{-- Pas d'assombrissement forcé par le navigateur en dehors du thème choisi par l'utilisateur lui-même (lisibilité, contrastes) --}}
<meta name="color-scheme" content="{{ $themePage === 'sombre' ? 'dark' : 'only light' }}">
{{-- Extensions d'assombrissement (Dark Reader) : elles effaceraient les couleurs d'état (payée, crédit, annulée), même par-dessus notre propre thème sombre --}}
<meta name="darkreader-lock">
{{-- Le logo de l'entreprise s'affiche dans l'onglet du navigateur --}}
<link rel="icon" href="{{ $logoOnglet }}">
<link rel="apple-touch-icon" href="{{ $logoOnglet }}">
{{-- Référencement (SEO) : description et aperçu de partage (WhatsApp, Facebook…), remplacés par page via @section('description', …) --}}
<meta name="description" content="@yield('description', 'Gérez votre commerce simplement : ventes, stock, clients, crédits et dépenses de votre boutique, sur ordinateur comme sur téléphone.')">
<link rel="canonical" href="{{ url()->current() }}">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:type" content="website">
<meta property="og:locale" content="fr_FR">
<meta property="og:url" content="{{ url()->current() }}">
<meta property="og:title" content="@yield('titre', config('app.name'))">
<meta property="og:description" content="@yield('description', 'Gérez votre commerce simplement : ventes, stock, clients, crédits et dépenses de votre boutique, sur ordinateur comme sur téléphone.')">
<meta property="og:image" content="{{ $logoOnglet }}">
<meta name="twitter:card" content="summary">
{{-- Pages privées (toute l'application sauf l'accueil, la vitrine et les pages légales) : jamais indexées, même si un lien venait à être partagé --}}
@unless (in_array(\Illuminate\Support\Facades\Route::currentRouteName(), ['accueil', 'inscription', 'legal.mentions', 'legal.conditions', 'legal.confidentialite', 'vitrine.index']))
    <meta name="robots" content="noindex, nofollow">
@endunless
{{-- Tout est hébergé sur le serveur : pas de dépendance à un CDN externe --}}
<link href="{{ asset('vendor/public-sans/public-sans.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('css/app.css') }}?v=33" rel="stylesheet">
@if ($marque)<style>:root { {{ $marque->variablesCss() }} }</style>@endif
