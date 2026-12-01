@extends('layouts.app')
@section('titre', 'Assistant chiffres')
@section('contenu')
    <div class="entete-page"><div><h1>Assistant chiffres</h1></div>
        <a href="{{ route('assistant-chiffres.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Retour</a>
    </div>
    <div class="bloc bloc-corps">
        <div class="small text-doux mb-1">Vous avez demandé :</div>
        <div class="fw-semibold mb-3">{{ $question }}</div>
        <div class="small text-doux mb-1">Réponse :</div>
        <div class="fs-5">{{ $reponse['reponse'] }}</div>
    </div>
@endsection
