@extends('layouts.app')
@section('titre', 'Assistant chiffres')
@section('contenu')
    <div class="entete-page"><div><h1>Assistant chiffres</h1><div class="text-doux">Des réponses chiffrées instantanées sur votre boutique, calculées directement dans l'application.</div></div></div>
    <div class="bloc">
        @foreach ($questions as $cle => $libelle)
            <div class="d-flex flex-wrap align-items-center gap-3 p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                <div class="flex-grow-1 fw-semibold">{{ $libelle }}</div>
                <a href="{{ route('assistant-chiffres.repondre', $cle) }}" class="btn btn-sm btn-primary"><i class="bi bi-arrow-right-circle me-1"></i>Voir la réponse</a>
            </div>
        @endforeach
    </div>

    @if ($iaActive)
        <div class="bloc bloc-corps mt-3">
            <div class="fw-semibold mb-2"><i class="bi bi-stars me-1"></i>Poser une question libre</div>
            <div class="small text-doux mb-2">L'assistant répond uniquement avec les chiffres de votre boutique, jamais en inventant une donnée.</div>
            <form method="post" action="{{ route('assistant-chiffres.poser') }}" class="d-flex gap-2">
                @csrf
                <input type="text" name="question" class="form-control" maxlength="300" placeholder="Ex. : Combien ai-je vendu de riz ce mois-ci ?" required>
                <button class="btn btn-primary"><i class="bi bi-send me-1"></i>Demander</button>
            </form>
        </div>
    @else
        <div class="small text-doux mt-3"><i class="bi bi-info-circle me-1"></i>Les questions libres (assistant IA) ne sont pas activées sur cette installation.</div>
    @endif
@endsection
