@extends('layouts.app')
@section('titre', 'Nouvelle inscription')
@section('contenu')
    <div class="entete-page"><div><h1>Nouvelle inscription</h1><div class="text-doux">Les frais sont répartis en mensualités, comme un crédit classique.</div></div></div>
    @if ($classes->isEmpty())
        <div class="alert alert-warning">Créez d'abord une <a href="{{ route('ecole.classes') }}" class="alert-link">classe</a>.</div>
    @else
        <form method="post" action="{{ route('ecole.store') }}" class="bloc bloc-corps row g-3" style="max-width:720px">
            @csrf
            <div class="col-md-6"><label class="form-label" for="classe_ecole_id">Classe</label>
                <select name="classe_ecole_id" id="classe_ecole_id" class="form-select" required>
                    @foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="nom">Nom de l'élève</label>
                <input name="nom" id="nom" class="form-control" required maxlength="80"></div>
            <div class="col-md-6"><label class="form-label" for="prenom">Prénom</label>
                <input name="prenom" id="prenom" class="form-control" maxlength="80"></div>
            <div class="col-md-6"><label class="form-label" for="date_naissance">Date de naissance (facultatif)</label>
                <input type="date" name="date_naissance" id="date_naissance" class="form-control" max="{{ now()->toDateString() }}"></div>

            <div class="col-12"><h2 class="h6 mb-1 mt-2">Responsable (parent)</h2></div>
            <div class="col-md-8"><label class="form-label" for="choixResponsable">Responsable existant</label>
                <input id="choixResponsable" list="listeResponsables" class="form-control" placeholder="Nom du responsable (laisser vide pour en créer un)" autocomplete="off">
                <input type="hidden" name="client_id" id="client_id">
                <datalist id="listeResponsables">@foreach ($clients as $c)<option data-id="{{ $c->id }}" value="{{ $c->nomComplet() }}{{ $c->telephone ? ' ('.$c->telephone.')' : '' }}">@endforeach</datalist></div>
            <div class="col-md-4"><label class="form-label" for="parent_telephone">Téléphone (si nouveau)</label>
                <input name="parent_telephone" id="parent_telephone" class="form-control"></div>
            <div class="col-12" id="blocNouveauParent"><label class="form-label small mb-1" for="parent_nom">Nom du nouveau responsable</label>
                <input name="parent_nom" id="parent_nom" class="form-control"></div>

            <div class="col-12"><h2 class="h6 mb-1 mt-2">Frais de scolarité</h2></div>
            <div class="col-md-6"><label class="form-label" for="produit_id">Nature des frais</label>
                <select name="produit_id" id="produit_id" class="form-select" required>
                    @foreach ($produits as $p)<option value="{{ $p->id }}" data-prix="{{ $p->prix_vente }}">{{ $p->designation }}</option>@endforeach</select>
                <div class="form-text">Pas de « Frais de scolarité » dans la liste ? <a href="{{ route('produits.create') }}" target="_blank">Créez-le</a> (un produit comme un autre).</div></div>
            <div class="col-md-6"><label class="form-label" for="montant">Montant total de l'année</label>
                <input name="montant" id="montant" data-montant inputmode="numeric" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label" for="tranches">Nombre de mensualités</label>
                <input type="number" name="tranches" id="tranches" min="2" max="24" value="9" class="form-control" required></div>
            <div class="col-md-4"><label class="form-label" for="premiere_echeance">Première échéance</label>
                <input type="date" name="premiere_echeance" id="premiere_echeance" value="{{ now()->toDateString() }}" min="{{ now()->toDateString() }}" class="form-control" required></div>

            <div class="col-12 d-flex gap-2 mt-2"><button class="btn btn-primary">Inscrire l'élève</button>
                <a href="{{ route('ecole.index') }}" class="btn btn-light">Annuler</a></div>
        </form>
    @endif
@endsection
@push('scripts')
<script>
(() => {
    const input = document.getElementById('choixResponsable'), idField = document.getElementById('client_id');
    const bloc = document.getElementById('blocNouveauParent'), options = [...document.querySelectorAll('#listeResponsables option')];
    const maj = () => {
        const opt = options.find(o => o.value === input.value);
        idField.value = opt ? opt.dataset.id : '';
        bloc.classList.toggle('d-none', !!opt);
        document.getElementById('parent_nom').required = !opt;
    };
    input.addEventListener('input', maj); maj();
    document.getElementById('produit_id').addEventListener('change', (e) => {
        const prix = e.target.selectedOptions[0]?.dataset.prix;
        if (prix) document.getElementById('montant').value = Number(prix).toLocaleString('fr-FR');
    });
})();
</script>
@endpush
