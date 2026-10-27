@extends('layouts.legal')
@section('titre', "Conditions d'utilisation")
@section('contenu')
    <p class="text-doux small">Texte proposé à titre indicatif : faites-le valider par un professionnel du droit avant publication.</p>

    <h2 class="h5 mt-4">1. Objet</h2>
    <p>{{ config('app.name') }} est un logiciel en ligne de gestion commerciale (caisse, stock, clients, trésorerie…) loué par abonnement. En créant une boutique, vous acceptez les présentes conditions.</p>

    <h2 class="h5 mt-4">2. Inscription et essai gratuit</h2>
    <p>La création d'une boutique ouvre une période d'essai de {{ config('gestion.jours_essai') }} jours, sans engagement ni paiement. Vous restez libre de ne pas continuer après l'essai : votre boutique est alors suspendue, vos données conservées, jamais supprimées sans préavis.</p>

    <h2 class="h5 mt-4">3. Formules et tarifs</h2>
    @if ($plans->isNotEmpty())
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead><tr><th>Formule</th><th class="text-end">Prix mensuel</th><th class="text-end">Utilisateurs</th><th class="text-end">Produits</th><th class="text-end">Boutiques</th></tr></thead>
                <tbody>
                @foreach ($plans as $plan)
                    <tr>
                        <td>{{ $plan->nom }}</td>
                        <td class="text-end montant">{{ gnf($plan->prix_mensuel) }}</td>
                        <td class="text-end">{{ $plan->max_utilisateurs ?? 'Illimité' }}</td>
                        <td class="text-end">{{ $plan->max_produits ?? 'Illimité' }}</td>
                        <td class="text-end">{{ $plan->max_boutiques ?? 'Illimité' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p>Les tarifs en vigueur sont ceux affichés dans votre espace, page « Ma licence ». L'éditeur peut les faire évoluer ; tout changement de tarif ne s'applique pas à une période déjà payée.</p>

    <h2 class="h5 mt-4">4. Paiement</h2>
    <p>Le paiement se fait en ligne (Orange Money, MTN Mobile Money ou autre moyen proposé) ou selon les modalités indiquées dans votre espace. Au-delà de l'échéance et du délai de grâce éventuel, l'accès à la boutique est suspendu jusqu'au paiement ; vos données restent conservées.</p>

    <h2 class="h5 mt-4">5. Vos données</h2>
    <p>Les ventes, produits, clients et autres informations que vous saisissez vous appartiennent. Vous pouvez les exporter (Excel, PDF) à tout moment depuis votre espace. Voir notre <a href="{{ route('legal.confidentialite') }}">politique de confidentialité</a>.</p>

    <h2 class="h5 mt-4">6. Disponibilité et assistance</h2>
    <p>L'éditeur s'efforce d'assurer un service continu et répond aux demandes envoyées depuis le centre d'assistance intégré. Aucune disponibilité à 100 % n'est garantie (maintenance, incidents techniques).</p>

    <h2 class="h5 mt-4">7. Résiliation</h2>
    <p>Vous pouvez cesser d'utiliser le service à tout moment en ne renouvelant pas votre abonnement. L'éditeur peut suspendre un compte en cas de non-paiement prolongé ou d'utilisation contraire à ces conditions (fraude, atteinte au service).</p>

    <h2 class="h5 mt-4">8. Droit applicable</h2>
    <p>Les présentes conditions sont soumises au droit guinéen. Tout litige relève des juridictions compétentes de Guinée, à défaut de résolution amiable.</p>
@endsection
