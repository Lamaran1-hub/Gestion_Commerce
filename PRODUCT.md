# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Commerçants guinéens, du commerce de détail solo (un seul comptoir) jusqu'aux PME multi-boutiques et grossistes — confirmé par l'utilisateur : « les deux, du commerçant solo au multi-boutiques », ce qui correspond aux formules existantes (Démarrage = 1 boutique, Commerce = 3, Entreprise = illimité). Rôles réels à l'intérieur d'une boutique : administrateur (gérant/propriétaire) et vendeur(s) avec droits différenciés (ex. remise ou annulation soumises à l'accord d'un responsable). Au niveau plateforme, un propriétaire/éditeur du logiciel (super-administrateur) gère les licences de toutes les boutiques clientes.

## Product Purpose

Remplacer le cahier de vente, le suivi WhatsApp/Excel ou la mémoire du commerçant par un outil de caisse et de gestion complet : vente, stock, clients et crédits, trésorerie (espèces + mobile money + banque), équipe (pointage, commissions), en français et en francs guinéens. Succès = le commerçant sait chaque soir, au franc près, ce qu'il a vendu, ce qu'on lui doit et ce qu'il reste en rayon, sans tenue manuelle.

## Positioning

Confirmé par l'utilisateur : pensé pour la Guinée — intégration native Orange Money / MTN Mobile Money, francs guinéens (GNF), caisse qui fonctionne hors connexion (fonction « Caisse sans connexion »), relances clients par WhatsApp. Un logiciel de caisse étranger générique ne propose pas nativement ces rails de paiement ni cette tolérance aux coupures réseau.

## Operating Context

- Utilisé au comptoir, aussi bien sur téléphone Android d'entrée/milieu de gamme que sur ordinateur : barre de navigation dédiée sur mobile, tableaux convertis en cartes sur petit écran.
- Connectivité internet pas toujours fiable → la caisse est pensée pour fonctionner hors ligne et synchroniser ensuite.
- Paiements mixtes fréquents dans une même vente (espèces + Orange Money + MTN).
- Plusieurs vendeurs avec droits différenciés, souvent plusieurs personnes au comptoir dans la journée.
- Modèle SaaS : essai gratuit 14 jours, puis abonnement mensuel (3 formules), paiement en ligne via Djomy (Orange Money/MTN) ou hors ligne (infos saisies par l'éditeur), suspension — jamais suppression — en cas d'impayé après un délai de grâce.
- Marque blanche par boutique : chaque boutique remplace le nom et le logo génériques par les siens une fois un premier paiement reçu ; la marque de l'éditeur n'apparaît que le temps de l'essai ou d'un impayé.

## Capabilities and Constraints

- Couvre déjà : caisse/vente (scan code-barres, paiement mixte, mise en attente, devis/proforma, acompte, échéancier), stock (approvisionnement, inventaire, péremption, transferts, étiquettes), clients (crédits, fidélité, anniversaires), fournisseurs (dettes, retours), trésorerie multi-comptes, dépenses, équipe (pointage, avances sur salaire, commissions, objectifs), rapports (marges confidentielles par droit, TVA), vitrine en ligne publique avec commandes, campagnes publicitaires, centre d'aide intégré et assistance.
- Laravel 12 / PHP 8.2+, vues Blade rendues côté serveur (pas de SPA), Bootstrap 5 + Bootstrap Icons, JavaScript et CSS écrits à la main sans étape de build (pas de Vite ni npm côté front) — tout est servi depuis le serveur, aucune dépendance à un CDN externe.
- Interface entièrement en français ; locale et devise fixées (fr, GNF) — pas d'internationalisation prévue à ce jour.
- Tests Feature PHPUnit (327 au 2026-10-27) + scripts Playwright (tour, interactions, scénarios) exécutés sur une copie de démonstration isolée, jamais sur la base réelle.

## Brand Commitments

Nom affiché, logo et couleur sont volontairement neutres et personnalisables par chaque boutique (jetons CSS `--marque`, `--marque-fonce`, `--marque-pale`… dans `public/css/app.css`) : il n'y a pas d'identité visuelle fixe à préserver au niveau du produit lui-même, seulement des jetons de marque que chaque client reconfigure. Le nom générique actuel (« Gestion commerciale ») et son logo par défaut sont des espaces réservés, pas une marque à défendre.

## Evidence on Hand

Boutique de démonstration (« Boutique Démo Kindia », seed `DemoSeeder`) avec ~70 ventes, produits types quincaillerie/alimentation (ciment, tôle, riz, huile…), montants réalistes en GNF. Aucun témoignage ni étude de cas réels à ce jour — ne pas inventer de client cité, de logo partenaire ou de chiffre d'activité réel.

## Product Principles

1. Tout en français, en GNF, pensé pour une connectivité et un matériel modestes (hors ligne, téléphone d'entrée de gamme).
2. Chaque écran reste utilisable au comptoir, vite, par quelqu'un sans formation poussée — clarté et rapidité avant l'expression visuelle (mode Operate).
3. La marque appartient au commerçant, pas à l'éditeur : l'interface reste neutre et se reconfigure (logo/couleur) par boutique.
4. Les montants et le stock ne mentent jamais : exactitude et traçabilité (mouvements, journaux) priment sur toute autre considération.
5. Croître du commerçant solo à l'enseigne multi-boutiques sans rupture d'expérience — mêmes écrans, des formules qui ouvrent des capacités, jamais des interfaces différentes.

## Accessibility & Inclusion

Pas d'exigence réglementaire spécifique établie par l'utilisateur. Le code applique déjà des bonnes pratiques de base (focus clavier visible, contrastes suffisants, cibles tactiles sur mobile, `prefers-reduced-motion` respecté) — à maintenir, sans objectif WCAG formel fixé à ce jour.
