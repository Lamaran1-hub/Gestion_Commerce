@extends('layouts.app')
@section('titre', 'Classes')
@section('contenu')
    <div class="entete-page"><div><h1>Classes</h1></div></div>
    @can('ventes.creer')
        <form method="post" action="{{ route('ecole.classes.store') }}" class="bloc bloc-corps row g-2 mb-3" data-sans-confirmation>
            @csrf
            <div class="col-sm-5 col-md-3"><input name="nom" class="form-control form-control-sm" placeholder="Nom de la classe (ex. CM2 A)" required maxlength="60"></div>
            <div class="col-sm-4 col-md-3"><input name="niveau" class="form-control form-control-sm" placeholder="Niveau (facultatif)" maxlength="60"></div>
            <div class="col-sm-3 col-md-2"><button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-plus-lg me-1"></i>Ajouter</button></div>
        </form>
    @endcan
    <div class="bloc"><table class="table mb-0">
        <thead><tr><th>Classe</th><th>Niveau</th><th class="text-end">Élèves</th></tr></thead>
        <tbody>@forelse ($classes as $c)
            <tr><td><a href="{{ route('ecole.index', ['classe_ecole_id' => $c->id]) }}" class="fw-semibold">{{ $c->nom }}</a></td>
                <td>{{ $c->niveau }}</td><td class="text-end">{{ $c->eleves_count }}</td></tr>
        @empty
            <tr><td colspan="3" class="vide"><i class="bi bi-collection"></i>Aucune classe. Ajoutez-en une ci-dessus.</td></tr>
        @endforelse</tbody>
    </table></div>
@endsection
