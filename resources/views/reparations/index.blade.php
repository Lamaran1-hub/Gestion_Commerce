@extends('layouts.app')
@section('titre', 'Réparations')
@section('contenu')
    <div class="entete-page">
        <div><h1>Réparations</h1><div class="text-doux">Suivi des appareils pris en charge : diagnostic, pièces, main d'œuvre et livraison.</div></div>
        @can('ventes.creer')<a href="{{ route('reparations.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouvelle prise en charge</a>@endcan
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach (['' => 'En cours', 'livre' => 'Livrées', 'annule' => 'Annulées'] as $k => $l)
            <a href="{{ route('reparations.index', array_filter(['statut' => $k])) }}" class="btn btn-sm {{ request('statut', '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="bloc"><div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>N°</th><th>Appareil</th><th>Client</th><th>Panne</th><th class="text-end">Devis</th><th>Statut</th><th>Reçu le</th></tr></thead>
        <tbody>
        @forelse ($reparations as $r)
            <tr><td><a href="{{ route('reparations.show', $r) }}" class="fw-semibold">{{ $r->numero }}</a></td>
                <td>{{ $r->appareil }}{{ $r->numero_serie ? ' — '.$r->numero_serie : '' }}</td>
                <td>{{ $r->nomClient() }}</td>
                <td class="small text-doux">{{ \Illuminate\Support\Str::limit($r->panne, 60) }}</td>
                <td class="text-end montant">{{ $r->devis ? gnf($r->devis->total_ttc) : '—' }}</td>
                <td><span class="etat {{ $r->classeStatut() }}">{{ $r->libelleStatut() }}</span></td>
                <td class="small text-doux">{{ $r->created_at->format('d/m/Y') }}</td></tr>
        @empty
            <tr><td colspan="7" class="vide"><i class="bi bi-phone-vibrate"></i>Aucune réparation. Cliquez sur « Nouvelle prise en charge ».</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="mt-3">{{ $reparations->links() }}</div>
@endsection
