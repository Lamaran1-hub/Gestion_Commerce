@extends('layouts.app')
@section('titre', 'Élèves')
@section('contenu')
    <div class="entete-page">
        <div><h1>Élèves</h1></div>
        @can('ventes.creer')<a href="{{ route('ecole.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouvelle inscription</a>@endcan
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('ecole.index') }}" class="btn btn-sm {{ ! request('classe_ecole_id') ? 'btn-primary' : 'btn-outline-primary' }}">Toutes les classes</a>
        @foreach ($classes as $c)
            <a href="{{ route('ecole.index', ['classe_ecole_id' => $c->id]) }}" class="btn btn-sm {{ request('classe_ecole_id') == $c->id ? 'btn-primary' : 'btn-outline-primary' }}">{{ $c->nom }}</a>
        @endforeach
    </div>
    <div class="bloc"><div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>Élève</th><th>Classe</th><th>Responsable</th><th class="text-end">Reste à payer</th><th>État</th></tr></thead>
        <tbody>
        @forelse ($eleves as $e)
            <tr><td><a href="{{ route('ecole.show', $e) }}" class="fw-semibold">{{ $e->nomComplet() }}</a></td>
                <td>{{ $e->classe->nom }}</td>
                <td>{{ $e->responsable->nomComplet() }}@if ($e->responsable->telephone) <span class="small text-doux">{{ $e->responsable->telephone }}</span>@endif</td>
                <td class="text-end montant">{{ $e->vente ? gnf($e->vente->resteAPayer()) : '—' }}</td>
                <td>@if (! $e->vente)<span class="etat etat-neutre">Pas de frais</span>
                    @elseif ($e->vente->resteAPayer() === 0)<span class="etat etat-ok">À jour</span>
                    @elseif ($e->vente->creditEnRetard())<span class="etat etat-rupture">En retard</span>
                    @else<span class="etat etat-alerte">En cours</span>@endif</td></tr>
        @empty
            <tr><td colspan="5" class="vide"><i class="bi bi-mortarboard"></i>Aucun élève. Cliquez sur « Nouvelle inscription ».</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="mt-3">{{ $eleves->links() }}</div>
@endsection
