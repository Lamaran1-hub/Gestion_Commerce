@extends('layouts.app')
@section('titre', 'Messagerie')
@section('contenu')
    <div class="entete-page">
        <div><h1>Messagerie</h1><div class="text-doux">Le canal de la boutique, et vos messages directs avec les collègues de l'entreprise.</div></div>
        <a href="{{ route('messagerie.nouveau') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Nouveau message</a>
    </div>
    <div class="bloc">
        @php($dernierCanal = $canal->dernierMessage())
        <a href="{{ route('messagerie.show', $canal) }}" class="d-flex justify-content-between align-items-center p-3 text-decoration-none border-bottom">
            <div><div class="fw-semibold"><i class="bi bi-shop me-1"></i>{{ $canal->boutique->nom }} (canal de la boutique)</div>
                @if ($dernierCanal)<div class="small text-doux">{{ $dernierCanal->auteur->prenom }} : {{ $dernierCanal->corps ? \Illuminate\Support\Str::limit($dernierCanal->corps, 60) : ($dernierCanal->type === 'photo' ? 'Photo' : 'Note vocale') }}</div>@endif</div>
            @php($n = $service->nonLusPour($canal, $user))
            @if ($n)<span class="badge rounded-pill text-bg-primary">{{ $n }}</span>@endif
        </a>
        @forelse ($directs as $c)
            @php($dernier = $c->dernierMessage())
            <a href="{{ route('messagerie.show', $c) }}" class="d-flex justify-content-between align-items-center p-3 text-decoration-none border-bottom">
                <div><div class="fw-semibold"><i class="bi bi-person me-1"></i>{{ $c->nomPour($user) }}</div>
                    @if ($dernier)<div class="small text-doux">{{ $dernier->user_id === $user->id ? 'Vous' : $dernier->auteur->prenom }} : {{ $dernier->corps ? \Illuminate\Support\Str::limit($dernier->corps, 60) : ($dernier->type === 'photo' ? 'Photo' : 'Note vocale') }}</div>@endif</div>
                @php($n = $service->nonLusPour($c, $user))
                @if ($n)<span class="badge rounded-pill text-bg-primary">{{ $n }}</span>@endif
            </a>
        @empty
            <div class="p-3 text-doux small">Aucun message direct pour l'instant.</div>
        @endforelse
    </div>
@endsection
