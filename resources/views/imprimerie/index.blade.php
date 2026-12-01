@extends('layouts.app')
@section('titre', 'Commandes d\'impression')
@section('contenu')
    <div class="entete-page">
        <div><h1>Commandes d'impression</h1><div class="text-doux">Devis, bon à tirer (BAT) à valider par le client, puis impression et livraison.</div></div>
        @can('ventes.creer')<a href="{{ route('imprimerie.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouvelle commande</a>@endcan
    </div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach (['' => 'En cours', 'livree' => 'Livrées', 'annulee' => 'Annulées'] as $k => $l)
            <a href="{{ route('imprimerie.index', array_filter(['statut' => $k])) }}" class="btn btn-sm {{ request('statut', '') === $k ? 'btn-primary' : 'btn-outline-primary' }}">{{ $l }}</a>
        @endforeach
    </div>
    <div class="bloc"><div class="table-responsive"><table class="table table-hover">
        <thead><tr><th>N°</th><th>Description</th><th>Client</th><th class="text-end">Devis</th><th>Statut</th><th>Reçue le</th></tr></thead>
        <tbody>
        @forelse ($commandes as $c)
            <tr><td><a href="{{ route('imprimerie.show', $c) }}" class="fw-semibold">{{ $c->numero }}</a></td>
                <td class="small">{{ \Illuminate\Support\Str::limit($c->description, 60) }}{{ $c->quantite ? ' ('.$c->quantite.')' : '' }}</td>
                <td>{{ $c->nomClient() }}</td>
                <td class="text-end montant">{{ $c->devis ? gnf($c->devis->total_ttc) : '—' }}</td>
                <td><span class="etat {{ $c->classeStatut() }}">{{ $c->libelleStatut() }}</span></td>
                <td class="small text-doux">{{ $c->created_at->format('d/m/Y') }}</td></tr>
        @empty
            <tr><td colspan="6" class="vide"><i class="bi bi-printer"></i>Aucune commande. Cliquez sur « Nouvelle commande ».</td></tr>
        @endforelse
        </tbody>
    </table></div></div>
    <div class="mt-3">{{ $commandes->links() }}</div>
@endsection
