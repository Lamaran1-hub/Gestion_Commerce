<div class="d-flex flex-column {{ $moi ? 'align-items-end' : 'align-items-start' }}">
    <div class="small text-doux">{{ $moi ? 'Vous' : $m->auteur->nomComplet() }} · {{ $m->created_at->format('H:i') }}</div>
    <div class="p-2 rounded-3 {{ $moi ? 'text-bg-primary' : 'bg-light' }}" style="max-width:320px">
        @if ($m->type === 'photo')
            <a href="{{ route('messagerie.piece', $m) }}" target="_blank"><img src="{{ route('messagerie.piece', $m) }}" style="max-width:220px;border-radius:8px" alt="Photo"></a>
        @elseif ($m->type === 'audio')
            <audio controls src="{{ route('messagerie.piece', $m) }}"></audio>
        @else
            <div>{{ $m->corps }}</div>
        @endif
    </div>
</div>
