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
{{-- Tout est hébergé sur le serveur : pas de dépendance à un CDN externe --}}
<link href="{{ asset('vendor/public-sans/public-sans.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('css/app.css') }}?v=33" rel="stylesheet">
@if ($marque)<style>:root { {{ $marque->variablesCss() }} }</style>@endif
