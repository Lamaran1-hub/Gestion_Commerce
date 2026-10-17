{{-- Établir (ou refaire) l'échéancier : le reste à payer en tranches datées --}}
<details class="bloc-corps border-top py-2" id="formEcheancier" @if ($errors->has('tranches') || $errors->has('premiere')) open @endif>
    <summary class="small fw-semibold">{{ $tranches->isNotEmpty() ? 'Refaire l\'échéancier' : 'Payer en plusieurs tranches' }}</summary>
    <form method="post" action="{{ route('ventes.echeancier', $vente) }}" class="row g-2 mt-1"
          data-confirmer="Établir cet échéancier pour {{ gnf($vente->resteAPayer()) }} ?" data-confirmer-titre="Échéancier" data-confirmer-bouton="Oui, établir">
        @csrf
        <div class="col-4"><label class="form-label small mb-1" for="echeancier_tranches">Tranches</label>
            <input type="number" min="2" max="{{ \App\Services\Echeanciers::MAX_TRANCHES }}" name="tranches" id="echeancier_tranches" value="{{ old('tranches', 3) }}" class="form-control form-control-sm" required></div>
        <div class="col-8"><label class="form-label small mb-1" for="echeancier_periode">Fréquence</label>
            <select name="periode" id="echeancier_periode" class="form-select form-select-sm">
                @foreach (\App\Services\Echeanciers::PERIODES as $cle => $libelle)<option value="{{ $cle }}" @selected(old('periode', 'mois') === $cle)>{{ $libelle }}</option>@endforeach
            </select></div>
        <div class="col-12"><label class="form-label small mb-1" for="echeancier_premiere">Première tranche avant le</label>
            <input type="date" name="premiere" id="echeancier_premiere" class="form-control form-control-sm" required
                   value="{{ old('premiere', now()->addMonthNoOverflow()->toDateString()) }}" min="{{ now()->toDateString() }}" max="{{ now()->addYear()->toDateString() }}"></div>
        <div class="col-12 small text-doux" id="echeancierApercu" data-reste="{{ $vente->resteAPayer() }}"></div>
        <div class="col-12 d-grid"><button class="btn btn-sm btn-outline-primary">Établir l'échéancier</button></div>
    </form>
</details>
@push('scripts')
<script>
(() => {
    const n = document.getElementById('echeancier_tranches'), apercu = document.getElementById('echeancierApercu');
    if (!n || !apercu) return;
    const reste = Number(apercu.dataset.reste);
    const maj = () => {
        const k = Math.max(2, Math.min({{ \App\Services\Echeanciers::MAX_TRANCHES }}, Number(n.value) || 2));
        let t = Math.floor(reste / k);
        if (t >= 500) t = Math.floor(t / 500) * 500;
        const fmt = (v) => v.toLocaleString('fr-FR').replace(/ | /g, ' ') + ' GNF';
        const dernier = reste - t * (k - 1);
        apercu.textContent = t > 0 ? `${k} tranches de ${fmt(t)}` + (dernier !== t ? ` (la dernière : ${fmt(dernier)})` : '') : '';
    };
    n.addEventListener('input', maj);
    maj();
})();
</script>
@endpush
