@extends('layouts.legal')
@section('titre', 'Mentions légales')
@section('contenu')
    <p class="text-doux small">Texte proposé à titre indicatif : faites-le valider par un professionnel du droit avant publication, notamment pour les mentions propres à votre société (forme juridique, capital, RCCM, NIF).</p>

    <h2 class="h5 mt-4">Éditeur du logiciel</h2>
    <p>
        {{ \App\Support\Plateforme::get('societe', config('app.name')) }}@if (\App\Support\Plateforme::get('adresse'))<br>{{ \App\Support\Plateforme::get('adresse') }}@endif
        @if (\App\Support\Plateforme::get('rccm'))<br>RCCM : {{ \App\Support\Plateforme::get('rccm') }}@endif
        @if (\App\Support\Plateforme::get('nif'))<br>NIF : {{ \App\Support\Plateforme::get('nif') }}@endif
    </p>
    @if (\App\Support\Plateforme::get('email') || \App\Support\Plateforme::get('telephone'))
        <p>
            @if (\App\Support\Plateforme::get('email'))E-mail : {{ \App\Support\Plateforme::get('email') }}<br>@endif
            @if (\App\Support\Plateforme::get('telephone'))Téléphone : {{ \App\Support\Plateforme::get('telephone') }}@endif
        </p>
    @endif

    <h2 class="h5 mt-4">Hébergement</h2>
    <p>Le logiciel « {{ config('app.name') }} » est hébergé chez un prestataire d'hébergement web professionnel. Les coordonnées complètes de l'hébergeur sont communiquées sur demande à l'adresse ci-dessus.</p>

    <h2 class="h5 mt-4">Propriété intellectuelle</h2>
    <p>Le nom « {{ config('app.name') }} », son logo, son interface et son code sont la propriété de l'éditeur ci-dessus. Les données que vous saisissez (ventes, produits, clients…) restent votre propriété : voir notre <a href="{{ route('legal.confidentialite') }}">politique de confidentialité</a>.</p>

    <h2 class="h5 mt-4">Responsabilité</h2>
    <p>L'éditeur met tout en œuvre pour assurer la disponibilité et l'exactitude du logiciel, sans garantir une disponibilité continue. L'utilisation du logiciel pour la gestion de votre commerce reste sous votre responsabilité : vérifiez vos montants, vos stocks et vos documents avant de les transmettre à des tiers (clients, administration).</p>
@endsection
