@extends('layouts.app')
@section('titre', 'Nouveau message')
@section('contenu')
    <div class="entete-page"><div><h1>Nouveau message</h1><div class="text-doux">Choisissez un collègue de l'entreprise.</div></div></div>
    <div class="bloc">
        @forelse ($collegues as $c)
            <form method="post" action="{{ route('messagerie.direct.store', $c) }}" data-sans-confirmation>
                @csrf
                <button class="d-flex justify-content-between align-items-center p-3 w-100 border-0 bg-transparent text-start border-bottom">
                    <span><i class="bi bi-person me-1"></i>{{ $c->nomComplet() }}</span>
                    <span class="small text-doux">{{ $c->boutique?->nom }}</span>
                </button>
            </form>
        @empty
            <div class="p-3 text-doux small">Aucun autre membre dans votre entreprise.</div>
        @endforelse
    </div>
@endsection
