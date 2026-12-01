@extends('layouts.app')
@section('titre', 'Plan de salle')
@section('contenu')
    <div class="entete-page"><div><h1>Plan de salle</h1><div class="text-doux">Une table occupée affiche son addition en cours.</div></div></div>
    @can('parametres.gerer')
        <form method="post" action="{{ route('tables.store') }}" class="bloc bloc-corps row g-2 mb-3" data-sans-confirmation>
            @csrf
            <div class="col-sm-5 col-md-3"><input name="nom" class="form-control form-control-sm" placeholder="Nom de la table (ex. Table 5)" required maxlength="40"></div>
            <div class="col-sm-4 col-md-2"><input type="number" name="capacite" class="form-control form-control-sm" placeholder="Couverts" min="1" max="100"></div>
            <div class="col-sm-3 col-md-2"><button class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-plus-lg me-1"></i>Ajouter une table</button></div>
        </form>
    @endcan
    <div class="row g-3">
        @forelse ($tables as $t)
            @php($c = $t->commandeOuverte)
            <div class="col-6 col-md-4 col-lg-3">
                <a href="{{ route('tables.show', $t) }}" class="text-decoration-none">
                    <div class="bloc bloc-corps h-100 {{ $c ? 'border-warning' : '' }}">
                        <div class="d-flex justify-content-between align-items-start">
                            <div><div class="fw-bold fs-5">{{ $t->nom }}</div>
                                @if ($t->capacite)<div class="small text-doux">{{ $t->capacite }} couverts</div>@endif</div>
                            <span class="etat {{ $c ? 'etat-alerte' : 'etat-ok' }}">{{ $c ? 'Occupée' : 'Libre' }}</span>
                        </div>
                        @if ($c)<div class="mt-2 fw-semibold montant">{{ gnf($c->total()) }}</div>
                            <div class="small text-doux">{{ $c->lignes->count() }} ligne(s)</div>@endif
                    </div>
                </a>
            </div>
        @empty
            <div class="col-12 vide"><i class="bi bi-grid-3x3-gap"></i>Aucune table. @can('parametres.gerer')Ajoutez-en une ci-dessus.@endcan</div>
        @endforelse
    </div>
@endsection
