<!doctype html>
<html lang="fr">
<head>@include('layouts.tete')<title>{{ $code }}</title></head>
<body class="d-grid" style="min-height:100vh;place-items:center">
    <div class="text-center p-4" style="max-width:480px">
        <div class="display-4 fw-bold" style="color:var(--marque)">{{ $code }}</div>
        <h1 class="h4 mt-2">{{ $titre }}</h1>
        <p class="text-doux">{{ $message }}</p>
        <a href="{{ $boutonHref ?? url('/') }}" class="btn btn-primary">{{ $boutonTexte ?? "Revenir à l'accueil" }}</a>
    </div>
</body>
</html>
