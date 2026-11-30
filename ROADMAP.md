# Feuille de route

Dernière mise à jour : 2026-10-26. Objectif : lancer en ligne la semaine du 2 novembre 2026, pour votre propre boutique **et** pour ouvrir l'application à d'autres commerçants guinéens (SaaS — formules Démarrage/Commerce/Entreprise, essai 14 jours, paiement Djomy, inscription en libre-service déjà en place).

Ce document est la seule source des priorités : à chaque session, on prend l'élément non coché le plus haut dans la phase en cours (ou, une fois les phases 1-3 closes, le premier élément non coché du chantier actif le plus prioritaire — voir « Chantiers » plus bas), plutôt que de choisir au hasard. On le met à jour à la fin de chaque session (case cochée, note ajoutée, nouvel élément).

## Phase 1 — Avant la mise en ligne

- [x] Pages d'erreur stylées (403/404/500/503/429/419), message de droit refusé en français (2026-10-26)
- [x] Balayage complet (189 pages × 3 tailles, 549 clics, 52 formulaires) — aucune anomalie (2026-10-26)
- [x] Critique visuelle tableau de bord / caisse / produits — rien à corriger (2026-10-26)
- [ ] Changer le mot de passe du compte malamaranabarry19@gmail.com (encore celui d'installation — `php artisan securite:verifier` le signale)
- [ ] `.env` de production prêt : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, `LOG_LEVEL=warning` (voir `.env.example`)
- [ ] `php artisan securite:verifier` 100 % vert une fois le `.env` de production en place
- [ ] Djomy en identifiants et mode production (pas test), un paiement réel vérifié de bout en bout
- [ ] Sauvegardes : déjà programmées côté code (`routes/console.php` lance `sauvegarde:creer` chaque nuit à 2h). **Reste à faire par vous** : une seule tâche cron chez l'hébergeur (`* * * * * php artisan schedule:run`) + vérifier qu'une copie part bien hors serveur (2026-10-27)
- [ ] Nom de domaine + certificat HTTPS actifs (SSL gratuit Hostinger)
- [x] Pages légales : mentions légales / conditions d'utilisation (formules et prix réels) / confidentialité — liées depuis l'accueil, la connexion, l'inscription et leur pied de page mutuel ; RCCM/NIF ajoutés dans Réglages éditeur (2026-10-27). **À faire par vous** : relire/faire valider ces textes par un professionnel du droit avant publication, et renseigner société/adresse/RCCM/NIF/e-mail/téléphone dans `/admin/parametres`.

## Phase 2 — Jour de la mise en ligne

- [ ] Déploiement (skill Hostinger quand vous êtes prêt)
- [ ] Vérification à froid sur le vrai domaine : connexion, une vente test, un export PDF, un e-mail réellement reçu
- [ ] Données de test supprimées de la vraie base ; confirmer que la copie de démo (port 8012, SQLite) ne touche jamais la production
- [ ] Votre propre boutique créée/migrée en conditions réelles

## Phase 3 — Rampe SaaS (semaines suivant le lancement)

- [ ] Rédiger et publier les pages légales (ci-dessus)
- [ ] Vérifier le parcours « Créer ma boutique » → essai 14 jours → paiement Djomy → activation, de bout en bout, avec un vrai numéro
- [ ] Canal d'assistance opérationnel (téléphone/WhatsApp dans Paramètres plateforme, centre Assistance déjà en place) — vérifier qu'une demande arrive bien et qu'on peut y répondre
- [ ] 2-3 commerçants pilotes réels onboardés à la main (pas en libre-service au début) pour détecter les frictions avant l'ouverture publique
- [ ] Après retours pilotes : corriger, puis ouvrir l'inscription publique plus largement
- [ ] Suivi basique : qui s'inscrit, qui paie, qui décroche en essai (déjà visible côté `/admin`, à surveiller activement les premières semaines)

## Phase 4 — Cadence de développement continue

Protocole à suivre à chaque session de développement, pour ne pas repartir de zéro ni zigzaguer :

1. Ouvrir ce fichier, prendre le premier élément non coché de la phase en cours (sinon le premier élément non coché du chantier actif le plus prioritaire, voir « Chantiers »).
2. Implémenter : code + tests Feature (`php artisan test` doit rester 100 % vert).
3. `php artisan sauvegarde:creer`, migrer (locale **et** copie de démo si besoin).
4. Tester dans le navigateur sur la copie de démo (port 8012) — jamais sur la vraie base.
5. Cocher la case ici, noter ce qui a été trouvé/corrigé, committer.
6. Rapport en français : ce qui a changé, ce qui a été testé, ce qui reste.

Priorité quand plusieurs choses sont possibles : **sécurité/correction de bug réel > élément de phase en cours > demande explicite de l'utilisateur > chantier actif le plus prioritaire > polish visuel**. Ne pas relancer un balayage ou une critique visuelle générale sans raison : les derniers (2026-10-26) sont propres — repartir plutôt d'un retour utilisateur réel ou d'un module non encore passé en revue.

## Chantiers (après la phase 3)

Remplace l'ancien backlog non ordonné (2026-11-02) : l'application est déjà mature (69 contrôleurs, 62 modèles, 13 services, 327 tests, quasiment aucune dette signalée dans le code) et la Phase 1 est quasi close, donc le travail qui reste n'est plus « une liste plate de choses à faire » mais quelques fils thématiques distincts. Une session choisit un chantier actif dans l'ordre ci-dessous (A avant B avant C...), sauf retour utilisateur explicite ou bug réel qui passe toujours devant, puis prend le premier élément non coché à l'intérieur de ce chantier. Un chantier sans case non cochée est clos ; on passe au suivant.

### Chantier A — Finir la mise en ligne (bloquant)

Ce sont les cases non cochées des Phases 1 et 2 plus haut ; rien à dupliquer ici. Ce chantier se vide avec elles et n'existe plus une fois qu'elles sont toutes cochées.

### Chantier B — Rampe SaaS pilote

Ce sont les cases non cochées de la Phase 3 plus haut ; rien à dupliquer ici.

### Chantier C — Observabilité et robustesse en production

Une fois du vrai trafic (boutique réelle + pilotes), vérifier que l'application tient dans la durée plutôt que d'imaginer des problèmes :

- [x] Restaurer réellement une sauvegarde, pas seulement vérifier que `sauvegarde:creer` s'exécute (2026-11-04) : nouveau test Feature (`test_sauvegarde_se_restaure_integralement`) qui réimporte le `.sql.gz` produit dans une base SQLite neuve et compare le nombre de lignes table par table. Premier essai : échec réel (`no such table: main.entreprises`) — les tables sont dumpées par ordre alphabétique, pas par dépendance, et une table dont le nom vient avant celle qu'elle référence (ex. `lignes_vente` avant `produits`) viole sa propre clé étrangère à la réimportation. Corrigé dans `app/Services/Sauvegarde.php` : ajout de `PRAGMA foreign_keys = OFF;`/`= ON;` autour du dump SQLite, même principe que `SET FOREIGN_KEY_CHECKS` déjà en place pour MySQL. Suite complète toujours verte (328 tests). Ce bug ne touchait pas MySQL/Hostinger (déjà protégé), mais aurait fait échouer toute restauration testée sur une copie de démo SQLite.
- [ ] Vérifier la robustesse du webhook Djomy en trafic réel (signature, rejeu, délai) une fois les premiers paiements réels passés
- [ ] Surveiller les logs de production pendant les premières semaines (plutôt que relancer un balayage général) et corriger ce qui apparaît réellement
- [ ] Si un commerçant dépasse les volumes déjà testés (2 500 produits / 1 500 clients / 8 000 ventes), refaire la vérification de performance faite le 2026-10-30 à sa échelle réelle

### Chantier D — Dette technique ciblée (opportuniste, jamais en bloc)

Pas de sprint de refonte : seulement quand une zone précise devient pénible à maintenir en la retouchant pour une autre raison.

- [ ] Si un contrôleur grossit au point de devenir dur à suivre, en extraire un service (même logique que `VenteService` / `StockService` / `CaisseService` / `DevisService`), à ce moment-là seulement

### Chantier E — Mesure et croissance commerciale (post-pilotes)

- [ ] Formaliser un seuil d'alerte simple sur `/admin` (ex. % d'essais convertis en payants, délai moyen avant premier paiement) plutôt que de regarder les chiffres sans repère
- [ ] Avant l'ouverture publique large, évaluer une relance automatique (e-mail ou WhatsApp) des essais arrivés en fin de période sans avoir payé

### Chantier F — Gestion commerciale complète (demande explicite de l'utilisateur, 2026-11-20) — clos

Suite à « Fais de cette application une application complète de gestion commerciale », 3 manques réels identifiés dans les domaines choisis (comptabilité, achats, multi-boutiques) — l'essentiel existait déjà (journal SYSCOHADA, cycle commande→réception, vue d'ensemble réseau), ce sont des compléments ciblés, pas une refonte. Plan détaillé dans la session du 2026-11-20. Les 3 éléments sont faits — chantier clos.

- [x] Grand livre + balance générale (comptes SYSCOHADA, solde reporté et solde final), construits sur le journal comptable déjà existant (2026-11-20)
- [x] Accord du responsable sur une commande fournisseur au-delà d'un seuil configurable (même mécanisme que la remise à la caisse) (2026-11-20) : nouveau réglage `seuil_accord_achat` (Paramètres → Règles de gestion, vide = jamais demandé). Repéré en testant dans le navigateur : le premier essai échouait avec « doit être un nombre entier » — il manquait le passage par `montant_saisi()` sur ce champ dans `ParametreController::update()` (les montants GNF sont saisis avec séparateurs de milliers), corrigé et couvert par un test dédié (`ParametresTest::test_seuil_accord_achat_saisi_avec_separateurs_de_milliers`).
- [x] Rapports consolidés (résultat, TVA, comptable, grand livre, balance) pour un réseau de boutiques, à destination d'un seul expert-comptable (2026-11-20) : sélecteur « Portée » sur `/rapports` (visible seulement si l'administrateur gère plusieurs boutiques), revérifié côté serveur (jamais confiance au seul paramètre `portee`). Les rapports consolidés gagnent une colonne « Boutique ». Bug trouvé en testant dans le navigateur (pas en rapport avec la portée) : la sous-requête `whereHas('vente', ...)` utilisée par le journal comptable et le compte de résultat porte sur le modèle `Vente`, qui a son propre scope global — en mode consolidé, ce scope interne n'était pas ignoré, donc les paiements/points de fidélité d'une boutique autre que la courante disparaissaient du cumul ; corrigé en ignorant aussi ce scope à l'intérieur de la sous-requête.

### Chantier G — Finalisation fonctionnelle (demande explicite de l'utilisateur, 2026-11-30)

Suite à `docs/PROMPT_FINALISATION.md` : intégrer ce qui manque par rapport à deux logiciels de référence (ERP façon GUIERP/Dolibarr pour la liste produits, caisse multi-boutiques façon AyeCompta), un bloc par session, sans rien casser.

- [x] **Bloc 1 — Liste des produits niveau ERP** (2026-11-30) : filtres par colonne (réf., libellé, code-barre, catégorie, état vente, état achat, stock : tous/bas/rupture) passés en query string ; tri cliquable par colonne en liste blanche (`ProduitController::COLONNES_TRI`, aucune colonne libre dans `orderBy`) ; lignes par page et colonnes affichées mémorisées par utilisateur (nouvelle colonne JSON `users.preferences`, pas seulement en localStorage) ; sélection multiple et actions groupées (mettre en vente/hors vente, changer de catégorie, ajuster le prix de vente ±X % — tracé dans `HistoriquePrix` et respecte la règle de vente à perte, imprimer les étiquettes via `EtiquetteController`, archiver — jamais de suppression physique, une seule transaction, cloisonnement vérifié sur chaque identifiant reçu avec rejet 404 sinon) ; bandeau d'indicateurs en requêtes agrégées ; stock des autres boutiques du réseau en infobulle pour un gérant multi-boutiques (rapprochement par code-barres/désignation, une seule requête) ; export CSV ajouté (BOM UTF-8, séparateur `;`) en plus d'Excel/PDF, alignés sur les colonnes visibles ; mobile : conversion en cartes déjà en place réutilisée telle quelle, barre d'actions groupées sticky repositionnée au-dessus de la barre de navigation du bas (bug trouvé et corrigé en testant : les classes Bootstrap `d-flex`/`bottom-0`, toutes deux `!important`, empêchaient de masquer puis repositionner la barre — remplacées par une classe dédiée `.barre-actions-groupees`). Nouveau champ `produits.achat_actif` (état achat indépendant de l'état vente, façon Dolibarr tosell/tobuy), avec bascule sur la fiche produit. Nouveaux tests (`ProduitListeErpTest`, 9 tests), suite complète toujours verte (348 tests). Testé dans le navigateur sur la copie de démo (filtres, tri, préférences mémorisées, actions groupées avec confirmation, export CSV, étiquettes, affichage mobile sans débordement horizontal).
- [x] **Bloc 2 — Code personnel et changement rapide de vendeur à la caisse** (2026-11-30) : code personnel de 4 à 6 chiffres par utilisateur (`app/Services/CodePersonnel.php`), haché, unique par boutique (rejette aussi les codes trop faciles : 1111, 1234…), choisi/changé/retiré depuis son profil, réinitialisable par le gérant depuis la fiche utilisateur. Bouton « Changer de vendeur » à la caisse (et dans le menu, partout dans l'appli) : la vente en cours est attribuée au bon vendeur (commissions, objectifs) via un simple repère « caissier actif » en session (`caissierActif()`, `app/helpers.php`) — **jamais** de ré-authentification : l'identité Laravel réellement connectée et tous ses droits restent inchangés tout du long (seul `Vente.user_id` change ; le tiroir, les paiements et la clôture de caisse restent ceux de la session réelle). 5 codes faux bloquent la saisie 5 minutes (`RateLimiter`) et sont tracés dans le journal. Droit « voir prix d'achat et bénéfice » (`produits.prix_achat`) : déjà appliqué partout (caisse, fiche produit, tableau de bord, exports) avant ce bloc, vérifié et confirmé par un nouveau test plutôt que dupliqué. Nouveaux tests (`CodePersonnelTest`, 6 tests), suite complète toujours verte (354 tests). Un bug trouvé et corrigé en testant dans le navigateur : le bouton « Réinitialiser le code personnel » (fiche utilisateur) était imbriqué dans le formulaire d'édition de l'utilisateur — HTML interdisant les formulaires imbriqués, le clic déclenchait silencieusement l'enregistrement du profil au lieu de la réinitialisation ; corrigé en sortant ce formulaire du formulaire principal (même motif que le formulaire de suppression d'un produit). Testé dans le navigateur sur la copie de démo : code faux (blocage après 5 essais), changement de vendeur sans jamais perdre l'identité/les droits de l'administrateur, vente attribuée au bon vendeur (vérifié aussi dans « L'équipe ce mois-ci » du tableau de bord), réinitialisation du code par le gérant.
- [ ] Bloc 3 — Tableau de bord « au franc près »
- [ ] Bloc 3 — Tableau de bord « au franc près »
- [ ] Bloc 4 — Crédits : relance en un geste
- [ ] Bloc 5 — Écrans par métier (réparation, pharmacie, alimentation, restaurant, école, imprimerie, BTP)
- [ ] Bloc 6 — Messagerie d'équipe
- [ ] Bloc 7 — Assistant chiffres
- [ ] Bloc 8 — Import de produits depuis une facture fournisseur

## Journal (sessions passées, chantiers déjà clos)

- [x] Critique visuelle des écrans non encore vus (2026-10-28) : vitrine publique, admin/propriétaire, e-mails transactionnels. Admin/propriétaire et e-mails déjà cohérents, rien à changer. Vitrine publique (catalogue produits) : les produits sans photo affichaient une icône grise générique identique 14 fois de suite (effet « images cassées ») et les produits en rupture ne se distinguaient pas visuellement des produits disponibles — corrigé (`resources/views/vitrine/index.blade.php`) : fond du cadre photo à la teinte de marque de la boutique (`--marque-pale`, même principe que les avatars ailleurs dans l'appli) au lieu d'un gris neutre, et carte assombrie/icône en niveaux de gris pour les produits en rupture. Vérifié dans le navigateur (bureau + téléphone), suite de tests toujours 100 % verte (327 tests).
- [x] `PRODUCT.md` / `DESIGN.md` (skill impeccable) écrits à partir du code existant + 2 courtes séries de questions validées avec vous (2026-10-27) — sidecar `.impeccable/design.json` volontairement non généré (sert un panneau d'édition visuelle en direct non utilisé ici ; à faire si besoin un jour)
- [x] Critique visuelle des documents imprimés et d'un dernier écran (2026-10-29) : facture PDF, reçu thermique 80 mm, étiquettes de prix, profil utilisateur. Tous déjà soignés et cohérents — rien à corriger. À ce stade, la quasi-totalité de l'application a été passée en revue visuellement sur plusieurs sessions ; relancer un balayage généraliste a un rendement décroissant (voir note du 2026-10-26 plus haut). Si vous repérez un écran précis à améliorer, le signaler directement est plus efficace qu'un nouveau balayage.
- [x] Lien actif de la barre latérale adouci (2026-10-29) : suite à votre demande « style Silicon Valley », comparatif de 3 pistes visuelles présenté (identité actuelle raffinée / clair façon Stripe-Notion / sombre façon Vercel-Linear), vous avez choisi un mélange ciblé. Changé dans `public/css/app.css` : le lien actif de la barre latérale (bureau et tiroir mobile) n'a plus un fond vert plein, mais un fond neutre discret + texte en gras — le reste (fond papier, cartes, couleur de marque) ne change pas. Ce traitement rejoint d'ailleurs ce que `DESIGN.md` documentait déjà (seul le filet de 3px marque le lien actif, pas un remplissage). Vérifié bureau + tiroir mobile, suite de tests toujours verte (327 tests).
- [x] Page de connexion (et toutes les pages publiques : inscription, mot de passe oublié, installation) rafraîchies sur téléphone (2026-10-29) : sur mobile, le panneau de marque (logo, nom, accroche) est entièrement masqué — l'écran se résume à un formulaire blanc anonyme, surtout au retour (l'écran d'accueil animé ne s'affiche qu'une fois par session de navigateur). Ajouté un bandeau compact logo + nom de boutique en haut du formulaire sur mobile, avec le filet d'accent de 3px déjà utilisé en haut de l'application (`layouts/public.blade.php`, `public/css/app.css`), et resserré le remplissage sur très petit écran. Le bureau n'est pas touché (le panneau de marque y est déjà visible). Vérifié connexion + mot de passe oublié sur téléphone et bureau, connexion testée de bout en bout (demo@gngestion.com), suite de tests toujours verte (327 tests).
- [x] Index manquants corrigés après un test de volume réaliste (2026-10-30) : le backlog visuel et les vérifications de sécurité étant déjà propres, simulé dans une copie de démo à part un historique d'un commerçant établi (2 500 produits, 1 500 clients, 8 000 ventes) pour vérifier que l'appli reste rapide dans la durée — pas seulement avec les quelques dizaines d'enregistrements de démonstration. Trouvé : `lignes_vente` n'avait aucun index (jointe à `ventes` sur le tableau de bord et les rapports, à `produits` pour le réapprovisionnement/la péremption) et `ventes.client_id` n'était pas indexé (utilisé par les segments de la liste clients : « à relancer », « fidèles », « débiteurs »). Résultat mesuré : tableau de bord 2,5 s → 0,6 s, liste clients 4,3 s → 1,4 s. Ajout de 4 index (`database/migrations/2026_11_16_000001_index_performance_ventes.php`), migré en local et sur les copies de démo, suite de tests toujours verte (327 tests). Les autres pages (produits, ventes, rapports) étaient déjà rapides à ce volume.
- [x] Caisse : filtre par rayon et alerte de stock bas, à la demande explicite de l'utilisateur « inspire-toi des logiciels de pharmacie et fais mieux » (2026-11-13). Écran déjà très complet (scan caméra, paiement mixte, points de fidélité, avoir, carte cadeau…), donc pas de refonte — deux manques réels repérés par rapport aux logiciels de point de vente pharmacie/grande distribution : (1) aucun moyen de filtrer vite les produits par rayon alors que `categorie_id` existe déjà sur `Produit` et n'était pas exploité à la caisse ; (2) le stock bas (sous le seuil d'alerte) n'était pas distingué visuellement d'un stock confortable, seule la rupture totale était signalée. Ajouté : chips de catégories au-dessus de la grille produits (`VenteController::create`, `resources/views/ventes/caisse.blade.php`), filtrage combiné avec la recherche texte côté client, et un badge ambre (réutilise le jeton `--ambre` déjà utilisé pour `.etat-alerte` ailleurs dans l'appli) quand 0 < stock ≤ seuil d'alerte. Nouveau test Feature (`test_rayons_et_stock_bas_a_la_caisse`), suite complète toujours verte (329 tests), vérifié dans le navigateur sur la copie de démo (filtrage par catégorie, combinaison avec la recherche, ajout au ticket toujours fonctionnel).
- [x] Caisse : alerte FEFO (premier périmé, premier sorti) à la demande de poursuivre dans la même direction, après recherche documentée sur les logiciels de caisse pharmacie (Afrique de l'Ouest incluse : PharmaGest Sénégal, Djouri POS, FlexPharm, Bproo Pharma) et grand public (Square, Lightspeed, Loyverse) (2026-11-13). La recherche confirme que la quasi-totalité des fonctionnalités citées existent déjà dans l'appli (lots/péremption/FEFO via `App\Services\Peremption`, alertes de stock bas, scan code-barres, fidélité, avoir, carte cadeau, multi-paiement, réapprovisionnement, multi-boutiques, caisse hors connexion) — le seul vrai manque trouvé : le calcul FEFO existait déjà (rapport `stock.peremptions`, retrait des lots déjà périmés) mais restait un outil de back-office, jamais visible au moment de vendre. Ajouté à la caisse (`VenteController::create` et `rechercheProduits`, `resources/views/ventes/caisse.blade.php`) : badge « Périme dans N j : à écouler en priorité » sur les produits ayant un lot bientôt périmé (pas encore périmé — ceux-là sont déjà retirés du rayon par l'outil existant), derrière le même interrupteur de formule (`fonction('peremptions')`) que la page de péremptions. Nouveau test Feature (`test_la_caisse_signale_les_produits_a_perimer_bientot`), suite complète toujours verte (330 tests), vérifié dans le navigateur sur la copie de démo.
