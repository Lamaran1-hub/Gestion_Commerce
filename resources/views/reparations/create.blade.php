@extends('layouts.app')
@section('titre', 'Nouvelle prise en charge')
@section('contenu')
    <div class="entete-page"><div><h1>Nouvelle prise en charge</h1><div class="text-doux">Le devis (pièces, main d'œuvre) se fait une fois le diagnostic posé.</div></div></div>
    <form method="post" action="{{ route('reparations.store') }}" class="bloc bloc-corps row g-3" style="max-width:720px">
        @csrf
        <div class="col-md-8"><label class="form-label" for="choixClient">Client</label>
            <input id="choixClient" list="listeClients" class="form-control" placeholder="Nom du client (laisser vide si comptoir)" autocomplete="off" value="{{ old('client_nom') }}">
            <input type="hidden" name="client_id" id="client_id" value="{{ old('client_id') }}">
            <datalist id="listeClients">@foreach ($clients as $c)<option data-id="{{ $c->id }}" value="{{ $c->nomComplet() }}{{ $c->telephone ? ' ('.$c->telephone.')' : '' }}">@endforeach</datalist>
            <input type="hidden" name="client_nom" id="client_nom" value="{{ old('client_nom') }}"></div>
        <div class="col-md-4"><label class="form-label" for="client_telephone">Téléphone (si client comptoir)</label>
            <input name="client_telephone" id="client_telephone" value="{{ old('client_telephone') }}" class="form-control"></div>
        <div class="col-md-8"><label class="form-label" for="appareil">Appareil</label>
            <input name="appareil" id="appareil" value="{{ old('appareil') }}" class="form-control" placeholder="Ex. : Smartphone Samsung Galaxy A10" required></div>
        <div class="col-md-4"><label class="form-label" for="numero_serie">IMEI / n° de série</label>
            <input name="numero_serie" id="numero_serie" value="{{ old('numero_serie') }}" class="form-control"></div>
        <div class="col-12"><label class="form-label" for="panne">Panne signalée par le client</label>
            <textarea name="panne" id="panne" rows="3" class="form-control" required>{{ old('panne') }}</textarea></div>
        <div class="col-md-4"><label class="form-label" for="garantie_jours">Garantie sur la réparation (jours, facultatif)</label>
            <input type="number" min="0" name="garantie_jours" id="garantie_jours" value="{{ old('garantie_jours') }}" class="form-control"></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Enregistrer la prise en charge</button>
            <a href="{{ route('reparations.index') }}" class="btn btn-light">Annuler</a></div>
    </form>
@endsection
@push('scripts')
<script>
(() => {
    const input = document.getElementById('choixClient'), idField = document.getElementById('client_id'), nomField = document.getElementById('client_nom');
    const options = [...document.querySelectorAll('#listeClients option')];
    input.addEventListener('input', () => {
        const opt = options.find(o => o.value === input.value);
        idField.value = opt ? opt.dataset.id : '';
        nomField.value = opt ? '' : input.value;
    });
})();
</script>
@endpush
