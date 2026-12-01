@extends('layouts.app')
@section('titre', $r['titre'])
@section('contenu')
    <div class="entete-page"><div><h1>{{ $r['titre'] }}</h1>
        @if ($r['periode'])<div class="text-doux">{{ $r['periode'] }}</div>@endif
    </div>
        <a href="{{ route('assistant-chiffres.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Retour</a>
    </div>
    <div class="bloc bloc-corps">
        @if ($r['filtres'])<div class="small text-doux mb-2">{{ $r['filtres'] }}</div>@endif
        <div class="fs-3 fw-semibold mb-3">{{ $r['reponse'] }}</div>
        @if (! empty($r['detail']))
            <table class="table table-sm mb-0">
                @foreach ($r['detail'] as $ligne)
                    <tr><td>{{ $ligne['libelle'] }}</td><td class="text-end">{{ $ligne['valeur'] }}</td></tr>
                @endforeach
            </table>
        @endif
    </div>

    <div class="mt-3">
        @foreach ($questions as $cle => $libelle)
            @continue($cle === $question)
            <a href="{{ route('assistant-chiffres.repondre', $cle) }}" class="btn btn-sm btn-light mb-1">{{ $libelle }}</a>
        @endforeach
    </div>
@endsection
