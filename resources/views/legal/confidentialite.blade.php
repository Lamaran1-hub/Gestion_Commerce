@extends('layouts.legal')
@section('titre', 'Politique de confidentialité')
@section('contenu')
    <p class="text-doux small">Texte proposé à titre indicatif : faites-le valider par un professionnel du droit avant publication.</p>

    <h2 class="h5 mt-4">1. Quelles données sont collectées</h2>
    <ul>
        <li>Votre compte et votre boutique : nom, téléphone, e-mail, adresse, logo.</li>
        <li>Les données que vous saisissez pour gérer votre commerce : produits, ventes, clients, dépenses, pointages de votre équipe.</li>
        <li>Les informations techniques nécessaires au fonctionnement : connexion, appareils utilisés (pour la sécurité de votre compte).</li>
    </ul>

    <h2 class="h5 mt-4">2. Pourquoi ces données</h2>
    <p>Uniquement pour faire fonctionner votre espace de gestion (vendre, suivre le stock, encaisser, éditer vos documents) et pour la sécurité de votre compte. Aucune donnée n'est vendue ni partagée à des fins publicitaires.</p>

    <h2 class="h5 mt-4">3. Qui y a accès</h2>
    <p>Vous et les membres de votre équipe, selon les droits que vous leur donnez. L'éditeur du logiciel peut accéder techniquement aux données pour assurer la maintenance et répondre à vos demandes d'assistance, jamais pour un autre usage.</p>

    <h2 class="h5 mt-4">4. Conservation</h2>
    <p>Vos données sont conservées tant que votre boutique existe. En cas d'arrêt prolongé, elles restent conservées un temps raisonnable avant suppression définitive ; vous pouvez demander leur export ou leur suppression à tout moment.</p>

    <h2 class="h5 mt-4">5. Sécurité</h2>
    <p>Connexion chiffrée (HTTPS), mots de passe jamais stockés en clair, sessions chiffrées. L'accès à votre espace est protégé par votre mot de passe ; vous pouvez voir et fermer à distance les appareils connectés à votre compte (Mon profil → Appareils connectés).</p>

    <h2 class="h5 mt-4">6. Cookies</h2>
    <p>Seul un cookie technique de session est utilisé, nécessaire pour rester connecté. Aucun cookie publicitaire ni de mesure d'audience tiers (pas de Google Analytics ni équivalent).</p>

    <h2 class="h5 mt-4">7. Vos droits</h2>
    <p>Vous pouvez demander l'accès, la correction ou la suppression de vos données en écrivant à l'adresse indiquée dans nos <a href="{{ route('legal.mentions') }}">mentions légales</a>, ou depuis le centre d'assistance intégré à votre espace.</p>
@endsection
