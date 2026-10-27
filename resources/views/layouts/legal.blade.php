<!doctype html>
<html lang="fr">
<head>
    @include('layouts.tete')
    <title>@yield('titre') · {{ config('app.name') }}</title>
</head>
<body>
<header class="haut" style="position:static">
    <a href="{{ route('accueil') }}" class="d-flex align-items-center gap-2 text-reset text-decoration-none">
        <img src="{{ logo_plateforme() }}" alt="" style="width:32px;height:32px;object-fit:contain;border-radius:8px">
        <span class="fw-bold">{{ config('app.name') }}</span>
    </a>
</header>
<main class="py-5 px-3">
    <article class="mx-auto" style="max-width:70ch">
        <a href="{{ route('accueil') }}" class="text-doux small"><i class="bi bi-arrow-left me-1"></i>Retour à l'accueil</a>
        <h1 class="mt-3 mb-4">@yield('titre')</h1>
        @yield('contenu')
    </article>
</main>
<footer class="text-center text-doux small py-4" style="border-top:1px solid var(--ligne)">
    <div class="d-flex justify-content-center gap-3 flex-wrap mb-2">
        <a href="{{ route('legal.mentions') }}">Mentions légales</a>
        <a href="{{ route('legal.conditions') }}">Conditions d'utilisation</a>
        <a href="{{ route('legal.confidentialite') }}">Confidentialité</a>
    </div>
    © {{ date('Y') }} {{ \App\Support\Plateforme::get('societe', config('app.name')) }}
</footer>
</body>
</html>
