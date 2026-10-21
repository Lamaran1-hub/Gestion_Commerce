@extends('layouts.app')
@section('titre', 'Fournisseurs')
@section('contenu')
    <div class="entete-page"><h1>Fournisseurs</h1><a href="{{ route('fournisseurs.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouveau fournisseur</a></div>
    <form class="mb-3" style="max-width:420px"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="Rechercher par nom ou téléphone" aria-label="Rechercher un fournisseur" type="search"></form>
    <div class="bloc">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle" data-cartes="non">
                <thead><tr><th>Nom</th><th class="d-none d-md-table-cell">Contact</th><th class="d-none d-sm-table-cell">Téléphone</th><th class="d-none d-lg-table-cell">Adresse</th><th class="text-end d-none d-md-table-cell">Produits</th><th class="text-end">Total acheté</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                @forelse ($fournisseurs as $f)
                    <tr><td><a href="{{ route('fournisseurs.show', $f) }}" class="fw-semibold">{{ $f->nom }}</a>
                            <div class="small text-doux d-md-none">{{ collect([$f->contact, numero_affiche($f->telephone) ?: null])->filter()->implode(' · ') }}</div></td>
                        <td class="d-none d-md-table-cell">{{ $f->contact }}</td><td class="text-nowrap d-none d-sm-table-cell">{{ numero_affiche($f->telephone) }}</td><td class="text-doux d-none d-lg-table-cell">{{ $f->adresse }}</td>
                        <td class="text-end d-none d-md-table-cell">{{ $f->produits_count }}</td><td class="text-end montant text-nowrap">{{ gnf($f->total_appro ?? 0) }}</td>
                        <td class="text-end text-nowrap"><a href="{{ route('fournisseurs.edit', $f) }}" class="btn btn-sm btn-light" aria-label="Modifier {{ $f->nom }}"><i class="bi bi-pencil"></i></a>
                            <form method="post" action="{{ route('fournisseurs.destroy', $f) }}" class="d-inline" data-confirmer="Supprimer ce fournisseur ?">@csrf @method('delete')
                                <button class="btn btn-sm btn-light text-danger" aria-label="Supprimer"><i class="bi bi-trash"></i></button></form></td></tr>
                @empty
                    <tr><td colspan="7" class="vide"><i class="bi bi-building"></i>Aucun fournisseur.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $fournisseurs->links() }}</div>
@endsection
