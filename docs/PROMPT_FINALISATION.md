# ULTRA PROMPT — Finalisation de GnGestion (gestion commerciale multi-boutiques)

> À coller tel quel dans Claude Code (ou l'assistant IA de VS Code), ouvert à la racine du projet :
> `D:\IMP\Real_Project\Mes projets xampp\gestion_commerciale\app_gestion`

---

## 0. Ton rôle et ta mission

Tu es développeur Laravel senior sur **GnGestion**, une application SaaS de caisse et de gestion commerciale pour les commerçants guinéens (du comptoir unique au réseau de boutiques). L'application est **déjà mature** : Laravel 12, PHP 8.2+, 69 contrôleurs, 62 modèles, une cinquantaine de services, plus de 320 tests Feature, migrations jusqu'au 2026-11-20.

Ta mission : **finaliser** l'application en intégrant ce qui manque encore par rapport à deux logiciels de référence (voir §2), **sans rien casser ni réécrire ce qui existe**. Tu complètes, tu ne refais pas.

Deux maquettes HTML fonctionnelles servent de référence visuelle et fonctionnelle. Elles sont dans le projet :
- `docs/maquettes/liste-produits-erp.html` : liste des produits façon ERP (inspirée de GUIERP/Dolibarr)
- `docs/maquettes/caisse-multi-boutiques.html` : caisse, crédits, équipe (inspirée d'AyeCompta)

Ouvre-les dans un navigateur et lis leur code avant de commencer. **Ne copie pas leur style** : l'application garde son propre design (`DESIGN.md`). Reprends seulement le **comportement**.

---

## 1. Avant d'écrire une seule ligne

1. Lis dans cet ordre : `PRODUCT.md`, `DESIGN.md`, `ROADMAP.md`, `README.md`, `routes/web.php`, `app/helpers.php`.
2. Repère les conventions déjà en place et **réutilise-les** :
   - cloisonnement multi-entreprise et multi-boutique (scopes, `entreprise_id`, `boutique_id`, dossier `app/Models/Concerns`)
   - droits par `can:` (Gates/Rôles) et fonctions par formule via le middleware `fonction:`
   - services métier dans `app/Services` (`VenteService`, `StockService`, `CaisseService`, `NumeroService`…)
   - numérotation (`Compteur` / `NumeroService`), journal (`JournalActivite`), accord du responsable (`AccordResponsable`)
   - helpers de montants GNF (`montant_saisi()` et l'affichage des montants), liens WhatsApp existants
   - exports via `app/Exports/TableauExport.php` (Excel) et dompdf (PDF)
3. Pour chaque bloc du §3, vérifie d'abord **ce qui existe déjà** (grep dans `app`, `resources/views`, `database/migrations`, `tests`). Si une partie existe, complète-la au lieu d'en créer une seconde.
4. Annonce ton plan pour le bloc en cours (fichiers touchés, migrations, tests) en 10 lignes maximum, puis exécute.

---

## 2. Ce que les deux références apportent

### Référence A — Liste des produits façon ERP (GUIERP / Dolibarr)
- Barre de modules en haut et menu contextuel à gauche (Nouveau produit, Liste, Stocks bas, Services, Export)
- Tableau dense : Réf., Libellé, Code-barre, Catégorie, Prix de vente HT, Prix d'achat, Seuil d'alerte, Stock physique, État (vente), État (achat)
- **Filtres sous chaque titre de colonne**, tri en cliquant sur les titres, recherche globale, nombre de lignes par page (10/20/50/100)
- **Case à cocher par ligne et « tout sélectionner », puis actions groupées**
- Fiche produit en lecture avec prix TTC, marge et mouvements de stock
- Indicateurs en tête : nombre de produits et de services, valeur du stock au prix d'achat, produits sous le seuil d'alerte
- Export CSV/Excel de la vue filtrée

### Référence B — Caisse multi-boutiques (AyeCompta)
- Changement de boutique en haut de l'écran ; stock propre à chaque boutique, transferts
- **Chaque employé a un code personnel** ; le gérant voit tout et décide de ce que chacun voit (dont les prix d'achat et le bénéfice)
- Caisse tactile : produits par catégorie, panier, remise, paiement Espèces / Orange Money / MTN MoMo / Crédit client, ticket numéroté FAC-AAAA-NNNN
- Crédits : qui doit combien et depuis combien de jours, encaissement, **relance WhatsApp/SMS en un geste**
- Tableau de bord : ventes du jour, **bénéfice du jour**, tickets, crédits à encaisser, ventes sur 7 jours, plus vendus, stock bas
- **Écrans par métier** : réparation, pharmacie, alimentation, restaurant/maquis, école, imprimerie, BTP
- **Assistant** qui répond aux questions sur les chiffres réels et montre son calcul
- **Messagerie d'équipe** (texte, photos, notes vocales), distincte de WhatsApp
- Mode hors ligne (déjà présent dans GnGestion)

---

## 3. Travail à réaliser (dans cet ordre, un bloc par session)

Pour chaque bloc : critères d'acceptation **vérifiables**, tests Feature, puis une case ajoutée et cochée dans `ROADMAP.md` (nouveau « Chantier G — Finalisation fonctionnelle »).

### Bloc 1 — Liste des produits niveau ERP (`ProduitController@index`, `resources/views/produits/index.blade.php`)
Aujourd'hui la liste n'a que `q`, `categorie_id` et `etat`. À ajouter :
- [ ] Filtres par colonne (réf., libellé, code-barre, état vente, état achat, stock : tous / bas / rupture) passés en query string, donc la vue filtrée peut être mise en favori
- [ ] Tri par colonne côté serveur, en liste blanche de colonnes (aucune colonne libre dans `orderBy`)
- [ ] Choix du nombre de lignes par page (10/20/50/100), mémorisé par utilisateur
- [ ] Colonnes affichables au choix, mémorisées par utilisateur (préférence en base, pas en localStorage seul)
- [ ] Sélection multiple et actions groupées : mettre en vente / hors vente, changer de catégorie, ajuster les prix de vente de ±X % (passe par `HistoriquePrix`), imprimer les étiquettes (réutilise `EtiquetteController`), archiver. **Jamais de suppression physique** d'un produit qui a des ventes.
- [ ] Actions groupées protégées : droit `produits.gerer`, cloisonnement entreprise vérifié **sur chaque identifiant reçu**, une seule transaction, entrée dans `JournalActivite`
- [ ] Bandeau d'indicateurs (produits, services, valeur du stock au coût, sous le seuil) calculé en requêtes agrégées, sans charger tous les produits
- [ ] Colonne « stock de la boutique courante » et, pour le gérant multi-boutiques, le stock des autres boutiques en infobulle
- [ ] Export Excel/PDF existant aligné sur les filtres et colonnes visibles ; ajout du CSV (séparateur `;`, UTF-8 avec BOM pour Excel)
- [ ] Sur mobile : tableau en cartes (convention déjà en place), actions groupées dans une barre fixe en bas
- Tests : filtre, tri refusé sur colonne inconnue, action groupée sur un produit d'une autre entreprise rejetée (403/404), ajustement de prix tracé, performance correcte à 2 500 produits

### Bloc 2 — Code personnel et changement rapide de vendeur à la caisse
- [ ] Code personnel de 4 à 6 chiffres par utilisateur, **haché** (jamais stocké en clair), unique par boutique
- [ ] Sur la caisse partagée : bouton « Changer de vendeur », saisie du code, la vente est attribuée au bon vendeur (commissions et objectifs restent justes)
- [ ] 5 essais ratés → blocage de 5 minutes et entrée dans le journal ; s'appuyer sur `SecuriteConnexion` s'il couvre déjà ce cas
- [ ] Le gérant peut réinitialiser un code ; l'employé peut changer le sien depuis son profil
- [ ] Droit « voir prix d'achat et bénéfice » distinct : masqué partout (caisse, fiche produit, tableau de bord, exports) pour qui ne l'a pas
- Tests : code faux, blocage, attribution de la vente, masquage du prix d'achat

### Bloc 3 — Tableau de bord « au franc près »
Vérifier d'abord ce que `DashboardController` affiche déjà ; compléter seulement ce qui manque :
- [ ] Ventes du jour, **bénéfice du jour** (soumis au droit), tickets, crédits à encaisser, ventes des 7 derniers jours, 5 produits les plus vendus, produits sous le seuil
- [ ] Bascule boutique courante / tout le réseau pour le gérant
- [ ] Les graphiques restent en HTML/CSS ou SVG écrit à la main (pas de librairie CDN)

### Bloc 4 — Crédits : relance en un geste
Les liens WhatsApp existent déjà (39 fichiers) : uniformiser, ne pas dupliquer.
- [ ] Liste des clients débiteurs triée par montant et par ancienneté (jours depuis la plus vieille dette non soldée)
- [ ] Bouton « Relancer » : WhatsApp (`wa.me`, message prérempli avec montant, boutique, échéance) et SMS (`sms:`)
- [ ] Message de relance modifiable dans Paramètres, avec variables `{client}`, `{montant}`, `{boutique}`, `{jours}`
- [ ] Date de dernière relance enregistrée et affichée

### Bloc 5 — Écrans par métier (un métier par session)
`Boutique` a déjà un champ secteur/métier : s'en servir pour activer les écrans adaptés (en plus du middleware `fonction:` lié à la formule). Réutilise l'existant : `Acompte`, `EcheanceVente`, `Garantie`/`NumeroSerie`, `Peremption`, `ComposantKit`, `Livraison`. Ordre conseillé :
1. [ ] **Réparation** : fiche de prise en charge (client, appareil, IMEI/n° de série, panne, photos, devis, acompte), statuts (reçu → diagnostic → en réparation → prêt → livré), garantie, ticket imprimable, **message WhatsApp au client quand c'est prêt**, pièces consommées qui sortent du stock
2. [ ] **Pharmacie** : vente sur ordonnance (prescripteur, patient, n° d'ordonnance, scan joint), lots et péremption FEFO (déjà présents), alerte produits bientôt périmés
3. [ ] **Alimentation** : codes-barres balance, produits au poids, alertes de péremption
4. [ ] **Restaurant / maquis** : plan de tables, commandes par table, ticket cuisine, addition partagée, coût de revient d'un plat (réutilise les kits)
5. [ ] **École** : élèves, classes, inscriptions, frais mensuels, échéancier, reçu aux parents, liste des impayés par classe
6. [ ] **Imprimerie** : commande, bon à tirer (BAT) validé par le client, acompte, livraison
7. [ ] **BTP / bureau d'études** : chantiers, avancement en %, situations de travaux, paiements par étape (réutilise les échéanciers)
- Chaque métier : migration dédiée, service dédié, vues Blade, entrée de menu visible seulement si le métier est actif, tests Feature

### Bloc 6 — Messagerie d'équipe
- [ ] Fil par boutique et messages directs entre membres de l'entreprise
- [ ] Texte, photos (compressées côté serveur), notes vocales enregistrées dans le navigateur (`MediaRecorder`), pièces jointes en `storage` privé et servies via une route protégée
- [ ] Rafraîchissement simple par interrogation régulière (15 s) ; pas de WebSocket à ce stade
- [ ] Compteur de non-lus dans la barre de navigation ; cloisonnement entreprise strict ; taille et types de fichiers limités
- Tests : un employé d'une autre entreprise ne peut ni lire ni télécharger une pièce jointe

### Bloc 7 — Assistant chiffres
- [ ] Étape 1, sans IA externe : une page « Poser une question » avec des questions préparées (CA du mois, bénéfice par catégorie, meilleur vendeur, produit le plus rentable, clients qui doivent plus de 30 jours…), chacune branchée sur une fonction de service en lecture seule qui **affiche le calcul** (période, filtres, total)
- [ ] Étape 2, optionnelle et désactivée par défaut : questions libres via une API d'IA (clé dans `.env`), où le modèle ne peut appeler **que** ces fonctions en lecture seule, toujours cloisonnées sur l'entreprise et les droits de l'utilisateur ; il ne génère jamais de SQL
- [ ] Le droit « voir bénéfice » s'applique aussi aux réponses de l'assistant

### Bloc 8 — Import de produits depuis une facture fournisseur (en dernier)
- [ ] Photo/PDF de facture → lignes proposées (désignation, quantité, prix) → l'utilisateur valide → approvisionnement créé via `ApprovisionnementService`
- [ ] Sans IA : import Excel existant ; avec IA : lecture du document, toujours avec un aperçu à valider avant écriture

---

## 4. Règles non négociables

- **Stack** : Blade rendu côté serveur, Bootstrap 5 + Bootstrap Icons servis localement, JS/CSS écrits à la main, **pas de build front, pas de CDN, pas de SPA**.
- **Langue et devise** : interface 100 % en français, montants en GNF avec séparateurs de milliers ; toute saisie de montant passe par `montant_saisi()`.
- **Sécurité** : cloisonnement entreprise/boutique sur chaque requête et chaque identifiant reçu ; `FormRequest` ou `validate()` partout ; droits `can:` sur chaque route ; CSRF ; aucun secret en dur ; fichiers téléversés hors de `public`.
- **Données** : migrations additives seulement (jamais modifier une migration déjà jouée) ; transactions sur toute écriture multi-tables ; mouvements de stock tracés via `StockService`.
- **Design** : respecter `DESIGN.md` (couleurs forêt, Public Sans, rayons, composants) ; mobile Android d'entrée de gamme d'abord ; tableaux en cartes sous 600 px.
- **Performance** : pas de N+1 (eager loading), agrégats en SQL, index sur les nouvelles colonnes filtrées ou triées.
- **Hors ligne** : ne rien casser de la caisse sans connexion ; une nouvelle action de caisse doit soit fonctionner hors ligne, soit être clairement désactivée hors ligne.

---

## 5. Protocole de chaque session (celui de `ROADMAP.md`)

1. Prendre le premier élément non coché du bloc en cours.
2. `php artisan sauvegarde:creer` avant toute migration.
3. Coder, puis écrire les tests Feature : `php artisan test` doit rester **100 % vert**.
4. Migrer en local **et** sur la copie de démo ; tester dans le navigateur sur la copie de démo (port 8012), **jamais sur la vraie base**. Lancer les tests Playwright existants si l'écran touché en a.
5. Cocher la case dans `ROADMAP.md` avec la date et ce qui a été trouvé ou corrigé.
6. Commit en français dans le style existant : `Module : ce qui change` (ex. `Produits : actions groupées et filtres par colonne`).
7. Rapport final en français : ce qui a changé, ce qui a été testé, ce qui reste, et toute action que **Lamar** doit faire lui-même.

Commence maintenant par le §1, puis le **Bloc 1**.
