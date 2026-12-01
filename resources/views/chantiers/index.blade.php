@extends('layouts.app')
@section('titre', 'Chantiers')
@section('contenu')
    <div class="entete-page">
        <div><h1>Chantiers</h1></div>
        @can('ventes.creer')<a href="{{ route('chantiers.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouveau chantier</a>@endcan
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach (['en_cours' => 'En cours', 'termine' => 'Terminés', 'suspendu' => 'Suspendus'] as $k => $l)
            <a href="{{ route('chantiers.index', ['statut' => $k]) }}" class="btn btn-sm {{ request('statut', 'en_cours') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="bloc"><div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>N°</th><th>Chantier</th><th>Client</th><th class="text-end">Marché</th><th>Avancement</th><th class="text-end">Situations</th></tr></thead>
        <tbody>
        @forelse ($chantiers as $c)
            <tr><td><a href="{{ route('chantiers.show', $c) }}" class="fw-semibold">{{ $c->numero }}</a></td>
                <td>{{ $c->nom }}{{ $c->adresse ? ' — '.$c->adresse : '' }}</td>
                <td>{{ $c->client->nomComplet() }}</td>
                <td class="text-end montant">{{ gnf($c->montant_marche) }}</td>
                <td>
                    <div class="progress" style="height:8px;min-width:100px" role="progressbar" aria-valuenow="{{ $c->avancementActuel() }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width:{{ $c->avancementActuel() }}%"></div></div>
                    <span class="small text-doux">{{ $c->avancementActuel() }} %</span></td>
                <td class="text-end">{{ $c->situations_count }}</td></tr>
        @empty
            <tr><td colspan="6" class="vide"><i class="bi bi-cone-striped"></i>Aucun chantier. Cliquez sur « Nouveau chantier ».</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="mt-3">{{ $chantiers->links() }}</div>
@endsection
