@extends('layouts.app')
@section('titre', 'Nouveau chantier')
@section('contenu')
    <div class="entete-page"><div><h1>Nouveau chantier</h1></div></div>
    <form method="post" action="{{ route('chantiers.store') }}" class="bloc bloc-corps row g-3" style="max-width:720px">
        @csrf
        <div class="col-md-8"><label class="form-label" for="choixClient">Client</label>
            <input id="choixClient" list="listeClients" class="form-control" placeholder="Nom du client" autocomplete="off" value="{{ old('client_nom') }}">
            <input type="hidden" name="client_id" id="client_id" value="{{ old('client_id') }}">
            <datalist id="listeClients">@foreach ($clients as $c)<option data-id="{{ $c->id }}" value="{{ $c->nomComplet() }}{{ $c->telephone ? ' ('.$c->telephone.')' : '' }}">@endforeach</datalist>
            <input type="hidden" name="client_nom" id="client_nom" value="{{ old('client_nom') }}"></div>
        <div class="col-md-4"><label class="form-label" for="client_telephone">Téléphone (si nouveau)</label>
            <input name="client_telephone" id="client_telephone" value="{{ old('client_telephone') }}" class="form-control"></div>
        <div class="col-md-8"><label class="form-label" for="nom">Nom du chantier</label>
            <input name="nom" id="nom" value="{{ old('nom') }}" class="form-control" required placeholder="Ex. : Villa Keita, Kindia"></div>
        <div class="col-md-4"><label class="form-label" for="montant_marche">Montant du marché</label>
            <input name="montant_marche" id="montant_marche" data-montant inputmode="numeric" value="{{ old('montant_marche') }}" class="form-control" required></div>
        <div class="col-12"><label class="form-label" for="adresse">Adresse (facultatif)</label>
            <input name="adresse" id="adresse" value="{{ old('adresse') }}" class="form-control"></div>
        <div class="col-12"><label class="form-label" for="description">Description (facultatif)</label>
            <textarea name="description" id="description" rows="3" class="form-control">{{ old('description') }}</textarea></div>
        <div class="col-12 d-flex gap-2"><button class="btn btn-primary">Ouvrir le chantier</button>
            <a href="{{ route('chantiers.index') }}" class="btn btn-light">Annuler</a></div>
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
