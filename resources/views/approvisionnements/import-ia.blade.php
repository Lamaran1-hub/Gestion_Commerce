@extends('layouts.app')
@section('titre', 'Importer une facture fournisseur')
@section('contenu')
    <div class="entete-page"><div><h1>Importer une facture fournisseur</h1>
        <div class="text-doux">Une photo ou un PDF de la facture, et les lignes sont proposées pour une réception — à vérifier avant d'enregistrer.</div></div>
        <a href="{{ route('approvisionnements.create') }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Saisir à la main</a>
    </div>
    @if ($iaActive)
        <form method="post" action="{{ route('approvisionnements.import-ia.apercu') }}" enctype="multipart/form-data" class="bloc bloc-corps">
            @csrf
            <label class="form-label" for="fichier">Photo ou PDF de la facture</label>
            <input type="file" name="fichier" id="fichier" class="form-control" accept="image/jpeg,image/png,image/webp,application/pdf" required>
            <div class="form-text">Rien n'est enregistré avant que vous n'ayez vérifié et validé les lignes proposées sur le formulaire de réception.</div>
            <button class="btn btn-primary mt-3"><i class="bi bi-upload me-1"></i>Analyser le document</button>
        </form>
    @else
        <div class="bloc bloc-corps small text-doux"><i class="bi bi-info-circle me-1"></i>L'import de facture par IA n'est pas activé sur cette installation.
            Vous pouvez toujours <a href="{{ route('approvisionnements.create') }}">saisir la réception à la main</a>@if (fonction('import_catalogue')) ou <a href="{{ route('produits.import') }}">importer votre catalogue depuis un fichier Excel</a>@endif.</div>
    @endif
@endsection
