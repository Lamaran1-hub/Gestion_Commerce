@extends('layouts.app')
@section('titre', $nom)
@section('contenu')
    <div class="entete-page"><div><h1>{{ $nom }}</h1></div>
        <a href="{{ route('messagerie.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Messagerie</a></div>
    <div class="bloc">
        <div id="fil" style="max-height:60vh;overflow-y:auto" class="p-3 d-flex flex-column gap-2">
            @foreach ($messages as $m)
                @include('messagerie._message', ['m' => $m, 'moi' => $m->user_id === $user->id])
            @endforeach
        </div>
        <form id="formEnvoi" class="border-top p-3 d-flex gap-2 align-items-end" enctype="multipart/form-data">
            <div class="flex-grow-1"><textarea id="corps" rows="1" class="form-control" placeholder="Votre message…" maxlength="2000"></textarea></div>
            <input type="file" id="photo" accept="image/png,image/jpeg,image/webp" class="d-none">
            <button type="button" id="btnPhoto" class="btn btn-outline-secondary" title="Envoyer une photo" aria-label="Envoyer une photo"><i class="bi bi-image"></i></button>
            <button type="button" id="btnAudio" class="btn btn-outline-secondary" title="Enregistrer une note vocale" aria-label="Enregistrer une note vocale"><i class="bi bi-mic"></i></button>
            <button type="submit" class="btn btn-primary" id="btnEnvoyer"><i class="bi bi-send"></i></button>
        </form>
        <div id="etatAudio" class="px-3 pb-2 small text-danger d-none">Enregistrement… <button type="button" id="btnArreter" class="btn btn-sm btn-outline-danger ms-2">Arrêter et envoyer</button> <button type="button" id="btnAnnulerAudio" class="btn btn-sm btn-link">Annuler</button></div>
    </div>
@endsection
@push('scripts')
<script>
(() => {
    const fil = document.getElementById('fil');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const urlEnvoi = '{{ route('messagerie.store', $c) }}';
    const urlNouveaux = '{{ route('messagerie.nouveaux', $c) }}';
    let dernierId = {{ $messages->last()?->id ?? 0 }};
    fil.scrollTop = fil.scrollHeight;

    function bulle(m) {
        const div = document.createElement('div');
        div.className = 'd-flex flex-column ' + (m.moi ? 'align-items-end' : 'align-items-start');
        let contenu = '';
        if (m.type === 'photo') contenu = `<a href="${m.piece}" target="_blank"><img src="${m.piece}" style="max-width:220px;border-radius:8px" alt="Photo"></a>`;
        else if (m.type === 'audio') contenu = `<audio controls src="${m.piece}"></audio>`;
        else contenu = `<div>${echapper(m.corps)}</div>`;
        div.innerHTML = `<div class="small text-doux">${m.moi ? 'Vous' : echapper(m.auteur)} · ${m.heure}</div>
            <div class="p-2 rounded-3 ${m.moi ? 'text-bg-primary' : 'bg-light'}" style="max-width:320px">${contenu}</div>`;
        return div;
    }

    async function envoyer(donnees) {
        const r = await fetch(urlEnvoi, { method: 'POST', body: donnees, headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
        if (!r.ok) return;
        const m = await r.json();
        fil.appendChild(bulle(m));
        fil.scrollTop = fil.scrollHeight;
        dernierId = m.id;
    }

    document.getElementById('formEnvoi').addEventListener('submit', async (e) => {
        e.preventDefault();
        const corps = document.getElementById('corps').value.trim();
        if (!corps) return;
        const d = new FormData();
        d.append('corps', corps);
        document.getElementById('corps').value = '';
        await envoyer(d);
    });

    document.getElementById('btnPhoto').addEventListener('click', () => document.getElementById('photo').click());
    document.getElementById('photo').addEventListener('change', async (e) => {
        const fichier = e.target.files[0];
        if (!fichier) return;
        const d = new FormData();
        d.append('photo', fichier);
        await envoyer(d);
        e.target.value = '';
    });

    // Note vocale : enregistrée dans le navigateur (MediaRecorder), envoyée telle quelle
    let enregistreur = null, morceaux = [];
    document.getElementById('btnAudio').addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia) return;
        const flux = await navigator.mediaDevices.getUserMedia({ audio: true });
        morceaux = [];
        enregistreur = new MediaRecorder(flux);
        enregistreur.ondataavailable = (e) => morceaux.push(e.data);
        enregistreur.start();
        document.getElementById('etatAudio').classList.remove('d-none');
        document.getElementById('btnAudio').disabled = true;
        enregistreur.addEventListener('stop', () => flux.getTracks().forEach(t => t.stop()));
    });
    document.getElementById('btnArreter').addEventListener('click', () => {
        if (!enregistreur) return;
        enregistreur.addEventListener('stop', async () => {
            const blob = new Blob(morceaux, { type: 'audio/webm' });
            const d = new FormData();
            d.append('audio', blob, 'note.webm');
            await envoyer(d);
        }, { once: true });
        enregistreur.stop();
        document.getElementById('etatAudio').classList.add('d-none');
        document.getElementById('btnAudio').disabled = false;
    });
    document.getElementById('btnAnnulerAudio').addEventListener('click', () => {
        enregistreur?.stop();
        document.getElementById('etatAudio').classList.add('d-none');
        document.getElementById('btnAudio').disabled = false;
    });

    // Interrogation régulière (15 s) : pas de WebSocket à ce stade
    setInterval(async () => {
        const r = await fetch(`${urlNouveaux}?apres=${dernierId}`, { headers: { Accept: 'application/json' } });
        if (!r.ok) return;
        const nouveaux = await r.json();
        nouveaux.forEach(m => { fil.appendChild(bulle(m)); dernierId = m.id; });
        if (nouveaux.length) fil.scrollTop = fil.scrollHeight;
    }, 15000);
})();
</script>
@endpush
