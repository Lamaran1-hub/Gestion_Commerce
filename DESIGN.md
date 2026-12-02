---
name: Gestion commerciale
description: Caisse et gestion commerciale pour le commerce guinéen, pensée pour le comptoir — claire, chaleureuse, hors ligne.
colors:
  foret-vert: "#1F6F54"
  foret-vert-fonce: "#185742"
  foret-vert-pale: "#E9F1EE"
  foret-profond: "#14302A"
  papier: "#F4F6F3"
  ligne-sauge: "#DCE3DD"
  texte-encre: "#1C2622"
  doux-mousse: "#5E6B65"
  ambre-alerte: "#B7790B"
  ambre-pale: "#FBF1DC"
  rouge-alerte: "#B23A2E"
  rouge-pale: "#F8E3E0"
  succes-vert: "#1C5E43"
  succes-pale: "#E3F1EA"
typography:
  headline:
    fontFamily: "Public Sans, Segoe UI, Roboto, Arial, sans-serif"
    fontSize: "1.5rem"
    fontWeight: 700
    lineHeight: 1.2
    letterSpacing: "-0.01em"
  title:
    fontFamily: "Public Sans, Segoe UI, Roboto, Arial, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 700
    lineHeight: 1.3
  body:
    fontFamily: "Public Sans, Segoe UI, Roboto, Arial, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Public Sans, Segoe UI, Roboto, Arial, sans-serif"
    fontSize: "0.8rem"
    fontWeight: 600
    lineHeight: 1.2
rounded:
  pill: "999px"
  lg: "12px"
  md: "10px"
  sm: "8px"
  full: "50%"
spacing:
  xs: "0.25rem"
  sm: "0.5rem"
  md: "0.75rem"
  lg: "1.1rem"
  xl: "1.5rem"
components:
  button-primary:
    backgroundColor: "{colors.foret-vert}"
    textColor: "#ffffff"
    rounded: "6px"
    padding: "0.5rem 1rem"
  button-primary-hover:
    backgroundColor: "{colors.foret-vert-fonce}"
    textColor: "#ffffff"
  card:
    backgroundColor: "#ffffff"
    rounded: "{rounded.lg}"
    padding: "{spacing.lg}"
  status-pill-ok:
    backgroundColor: "{colors.succes-pale}"
    textColor: "{colors.succes-vert}"
    rounded: "{rounded.pill}"
  status-pill-alerte:
    backgroundColor: "{colors.ambre-pale}"
    textColor: "#7A5205"
    rounded: "{rounded.pill}"
  status-pill-danger:
    backgroundColor: "{colors.rouge-pale}"
    textColor: "{colors.rouge-alerte}"
    rounded: "{rounded.pill}"
---

# Design System: Gestion commerciale

## Overview

**Creative North Star: "Le Cahier du Comptoir"**

Un registre de comptoir devenu numérique : fond papier chaud, vert forêt pour l'autorité et la confiance, chiffres alignés comme dans un cahier tenu avec soin. Le ticket de caisse légèrement incliné sur l'écran de connexion n'est pas un ornement — c'est l'objet que ce logiciel remplace, montré comme preuve. Le système reste chaleureux et rassurant plutôt que froid ou technique : coins généreusement arrondis, tons pâles dérivés de la couleur de la boutique plutôt que du gris neutre, jamais d'esthétique fintech occidentale (pas de sombre, pas de verre dépoli, pas d'effet « tableau de bord financier »).

Chaque boutique porte sa propre couleur de marque (`--marque`, personnalisable) ; le vert forêt #1F6F54 documenté ici est la valeur par défaut de la plateforme, pas une couleur fixe du produit. Toute teinte pâle ou foncée dérivée de l'accent (`--marque-pale`, `--marque-fonce`) doit donc rester calculée depuis `--marque`, jamais codée en dur, pour que la personnalisation par boutique continue de fonctionner partout.

**Key Characteristics:**
- Plat par défaut (cartes = une bordure fine, jamais une ombre) ; l'ombre n'apparaît que pour ce qui flotte au-dessus de la page (fenêtres de confirmation, barre du bas, aperçu de reçu).
- Montants toujours en chiffres tabulaires, jamais coupés sur deux lignes, lisibles en un coup d'œil.
- Couleur de marque dynamique par boutique : le système ne doit jamais supposer une teinte fixe.
- Mobile-first assumé comme un usage réel (vendeur au comptoir sur téléphone d'entrée de gamme), pas comme un repli du bureau.

## Colors

Palette volontairement réduite : un seul accent (celui de la boutique), un fond papier chaud, et trois couleurs sémantiques pour les statuts (succès, alerte, danger) — jamais de couleur décorative supplémentaire.

### Primary
- **Vert Forêt** (`#1F6F54`, jeton `--marque`) : actions principales (boutons, liens actifs, focus), couleur par défaut de la plateforme — remplacée par la couleur choisie par chaque boutique. Dérivés calculés, jamais figés : **Vert Forêt Foncé** (`color-mix(in srgb, var(--marque) 78%, #000)`, ≈ `#185742` pour le vert par défaut) pour le survol/actif ; **Vert Forêt Pâle** (`color-mix(in srgb, var(--marque) 10%, #fff)`, ≈ `#E9F1EE`) pour les fonds de survol et de sélection.

### Neutral
- **Forêt Profonde** (`#14302A`) : fond de la barre latérale, des cartes KPI principales, du total de caisse et du panneau visuel des pages publiques — l'ancrage sombre du système, jamais utilisé pour du texte courant.
- **Papier** (`#F4F6F3`) : fond de page, chaud plutôt que blanc pur.
- **Ligne Sauge** (`#DCE3DD`) : toutes les bordures et séparateurs.
- **Encre** (`#1C2622`) : texte principal.
- **Mousse Douce** (`#5E6B65`) : texte secondaire, étiquettes, aide contextuelle.

### État (sémantique)
- **Vert Succès** (`#1C5E43` sur `#E3F1EA`) : vente payée, stock correct, statut « ok ».
- **Ambre Alerte** (`#B7790B` sur `#FBF1DC`) : stock sous le seuil, crédit, paiement partiel — jamais pour une erreur bloquante.
- **Rouge Danger** (`#B23A2E` sur `#F8E3E0`) : rupture, vente annulée — jamais pour une simple alerte.

### Named Rules
**La Règle de la Teinte Dérivée.** Toute couleur pâle ou foncée liée à la marque se calcule depuis `--marque` (via `color-mix`), jamais en hex fixe : le système doit rester correct quelle que soit la couleur choisie par la boutique.

## Thème sombre (au choix de l'utilisateur)

Le clair reste le défaut de la plateforme, choisi pour rester lisible en plein soleil sur un téléphone Android d'entrée de gamme — ça ne change pas. Mais certains utilisateurs (bureau, usage de nuit) préfèrent un thème sombre : chacun peut l'activer pour lui-même, depuis son menu de profil (`[data-theme="sombre"]` sur `<html>`, préférence personnelle `users.preferences.apparence.theme`, jamais un réglage de boutique). Pensé exprès dans l'esprit « Cahier du Comptoir » — jamais le bleu-nuit froid d'un ERP générique — en réutilisant la même famille de teintes forêt que la barre latérale, déjà sombre en clair comme en sombre.

### Palette sombre
- **Papier sombre** (`#171C1A`, jeton `--papier`) : fond de page, un charcoal tiède dérivé de la même famille que « Forêt Profonde », pas un gris neutre ni un bleu-nuit.
- **Surface** (`#1F2622`, jeton `--surface`, nouveau — vaut `#fff` en clair) : fond des cartes (`.bloc`), de l'en-tête, des champs de formulaire, des menus déroulants — légèrement plus clair que le papier sombre pour que les cartes se détachent, sans ombre (la Règle du Plat-par-Défaut continue de s'appliquer).
- **Ligne sombre** (`#333E38`) : bordures et séparateurs.
- **Encre claire** (`#EAEFEC`) : texte principal — un blanc cassé tiède, jamais blanc pur.
- **Mousse claire** (`#93A39B`) : texte secondaire.
- **Teintes dérivées de la marque** : `--marque-pale` se mélange vers `--surface` (pas vers le blanc) ; `--marque-fonce` se mélange vers le blanc (pas vers le noir) — sur fond sombre, assombrir l'accent le ferait disparaître, il faut l'éclaircir pour le survol/actif.
- **États sémantiques** : `--succes`/`--ambre`/`--rouge` gardent la même teinte de base ; seuls leurs fonds pâles (mélangés vers `--surface` au lieu d'être des pastels fixes) et leurs textes (`--succes-texte`/`--ambre-texte`/`--rouge-texte`, éclaircis pour rester lisibles sur fond sombre) changent.
- **Ce qui ne change jamais** : tout ce qui est déjà sombre en clair (barre latérale, cartes KPI, total de caisse, panneau des pages publiques, en-tête du méga-menu) reste tel quel dans les deux thèmes — c'est la même ancre « Forêt Profonde » depuis le début. Les reçus/tickets/étiquettes imprimés ou prévisualisés restent toujours blancs (un papier ne devient pas sombre), verrouillés par `darkreader-lock` et `color-scheme` sur ces pages.

### Named Rules
**La Règle du Jamais Par Défaut.** Le thème sombre n'est jamais choisi pour l'utilisateur ni pour la boutique : c'est une préférence personnelle, explicitement activée, jamais héritée ni devinée depuis le système d'exploitation.

## Typography

**Body & Display Font:** Public Sans (auto-hébergée, `vendor/public-sans`), avec repli système `Segoe UI, Roboto, Arial, sans-serif` — jamais de police chargée depuis un CDN externe.

**Character:** Une seule famille pour tout le système, pas de police d'affichage séparée : la hiérarchie vient du poids et de la taille, pas d'un changement de caractère. Reste sobre pour rester lisible vite, au comptoir.

### Hierarchy
- **Headline** (700, 1.5rem, -0.01em, line-height 1.2) : titre de page (`<h1>`).
- **Title** (700, 1.125rem) : titres de section/bloc (`<h2>`).
- **Body** (400, 0.9375rem, line-height 1.5) : texte courant ; mesure non contrainte explicitement mais les blocs de contenu restent étroits par construction (colonnes de formulaire, cartes).
- **Label** (600, 0.8rem) : étiquettes de montants secondaires, en-têtes de tableau, texte d'aide.
- **Montants** : toujours `font-variant-numeric: tabular-nums` et `white-space: nowrap` (classe `.montant`) — un prix ne saute jamais de ligne et les chiffres s'alignent en colonne.

### Named Rules
**La Règle du Chiffre Stable.** Un montant ne se coupe jamais sur deux lignes et s'aligne toujours en colonnes grâce aux chiffres tabulaires — l'exactitude visuelle de l'argent n'est jamais sacrifiée à la mise en page.

## Layout

- Bureau : barre latérale fixe de 250 px (`--foret`), contenu principal plafonné à 1400 px, padding 1.5rem.
- Sous 991,98 px : la barre latérale devient un tiroir plein écran (voile + fermeture), remplacée à l'écran par une barre de navigation fixe en bas (5 onglets, pouce-compatible) sur les pages hors caisse/admin.
- Sous 575,98 px : padding réduit à 1rem ; les filtres secondaires se replient derrière « Plus de filtres » ; les rangées de puces/onglets défilent au doigt sur une seule ligne plutôt que de s'empiler.
- Tableaux : convertis en cartes empilées sous 575,98 px (classe `en-cartes`, posée par JS seulement si la table déborde) — jamais de défilement horizontal silencieux.
- Caisse : grille à deux colonnes (produits à gauche, ticket à 400 px à droite, sticky) au-dessus de 1100 px ; une seule colonne en dessous, avec le total fixé en bas de l'écran sur petit mobile.
- Formulaires longs : sections titrées, colonne d'actions qui reste visible au défilement (`position: sticky`) à partir de 992 px.

## Elevation & Depth

Plat par défaut : les cartes (`.bloc`) n'ont qu'une bordure 1 px, jamais d'ombre. L'ombre est réservée à ce qui flotte réellement au-dessus du contenu de la page — une affordance fonctionnelle, pas une décoration.

### Shadow Vocabulary
- **Flottant léger** (`0 6px 24px rgba(0,0,0,.25)`) : bandeau de ventes hors ligne en attente.
- **Flottant moyen** (`0 -6px 18px rgba(20,48,42,.07)`) : barre de navigation fixe en bas, sur téléphone/tablette.
- **Flottant fort** (`0 24px 60px rgba(0,0,0,.25)`) : fenêtres de confirmation (actions sensibles).
- **Mise en scène** (`0 18px 40px rgba(0,0,0,.25)`, avec `rotate(-2deg)`) : l'aperçu de reçu sur les pages publiques — seul usage « décoratif » assumé, parce qu'il représente un vrai objet physique posé de travers.

### Named Rules
**La Règle du Plat-par-Défaut.** Une surface est plate au repos ; l'ombre n'apparaît que pour signaler qu'un élément flotte réellement au-dessus de la page (fenêtre, barre fixe, notification), jamais pour décorer une carte immobile.

## Shapes

Coins généreusement arrondis plutôt qu'anguleux, cohérents avec le ton « chaleureux et rassurant » : 12 px pour les cartes et blocs, 10 px pour les tuiles produit et le logo, 8 px pour les liens de navigation. Les statuts et filtres utilisent des pilules pleinement arrondies (999px) pour se distinguer visuellement des conteneurs. Les avatars et initiales sont des cercles parfaits (50%). Séparateur distinctif : trait **pointillé** (`border-top: 1px dashed`) entre les lignes d'un ticket de caisse — référence directe au ticket papier, jamais utilisé ailleurs que dans ce contexte.

## Components

### Buttons
- **Shape:** rayon Bootstrap par défaut (6px), jamais de bouton carré ni pleinement arrondi.
- **Primary:** fond `--marque` (couleur de la boutique), texte blanc ; jamais le bleu Bootstrap par défaut, y compris sur les badges et `.bg-primary`/`.text-primary` génériques (surchargés globalement).
- **Hover / Focus:** fond `--marque-fonce` au survol ; anneau de focus 2px `--marque` avec décalage 2px (`:focus-visible`), toujours visible au clavier.
- **Outline / Ghost:** bordure et texte `--marque-fonce`, fond plein au survol.

### Status Pills (`.etat`)
- **Style:** fond pâle + texte foncé de la même famille sémantique (succès/alerte/danger/neutre), jamais de pastille pleine couleur vive.
- **State:** `white-space: nowrap` systématique — un statut ne se coupe jamais sur deux lignes dans un tableau.

### Cards / Containers (`.bloc`)
- **Corner Style:** 12px.
- **Background:** blanc plein sur fond papier.
- **Shadow Strategy:** aucune (voir Elevation & Depth) — seule la bordure `--ligne` sépare la carte du fond.
- **Border:** 1px `--ligne`.
- **Internal Padding:** 1.1rem (`.bloc-corps`), en-tête 0.9rem/1.1rem avec séparateur.

### Inputs / Fields
- **Style:** fond blanc, bordure Bootstrap par défaut.
- **Focus:** bordure `--marque` + halo `color-mix(in srgb, var(--marque) 22%, transparent)`.
- **Erreur:** message rouge sous le champ, focus automatique sur le premier champ en erreur après soumission.

### Navigation
- **Bureau :** barre latérale sombre (`--foret`) ; une rubrique est un bouton qui ouvre un **méga-menu** (modale Bootstrap plein écran sous le point de rupture tablette, large au-dessus) listant ses liens en grille de cartes (`.mega-grille`/`.mega-carte`), plutôt qu'un dépliage sur place — inspiré d'ERPAG, mais gardé dans la palette claire/chaleureuse de la plateforme (jamais sombre). Une rubrique à un seul lien reste un lien direct, sans méga-menu inutile. Lien actif (bouton de rubrique ou carte) marqué par un filet de 3px de la couleur de marque sur le bord intérieur gauche, plus un fond `--marque-pale` pour la carte.
- **Mobile/Tablette :** barre fixe en bas à 5 onglets, bouton central « Vendre » mis en avant (pastille pleine couleur de marque) ; la barre latérale devient un tiroir plein écran avec voile, et le méga-menu d'une rubrique s'ouvre par-dessus en plein écran (une seule colonne).
- **État actif :** toujours signalé par la couleur de marque, jamais par un simple changement de gras seul.
- **Note d'implémentation :** les modales de méga-menu sont rendues hors de `<aside class="barre">` (via `@push('modales')`, affiché dans `app.blade.php`) car celle-ci passe en `transform: translateX(...)` sous 992px, ce qui casserait le `position: fixed` d'une modale Bootstrap imbriquée dedans.

### Caisse (tuiles produit) — composant signature
Grille de tuiles cliquables (`.produit-tuile`) : nom sur deux lignes équilibrées, prix aligné en bas, retour tactile (`scale(.97)` au clic). Produit en rupture : bordure en tirets, fond papier, jamais simplement grisé à faible opacité — reste lisible mais visiblement indisponible.

## Do's and Don'ts

### Do:
- **Do** calculer toute teinte dérivée de la marque via `color-mix()` depuis `--marque`, jamais en couleur fixe.
- **Do** garder les montants en `tabular-nums`, sur une seule ligne, alignés à droite dans les tableaux.
- **Do** réserver l'ombre à ce qui flotte réellement au-dessus de la page (La Règle du Plat-par-Défaut).
- **Do** garder un anneau de focus visible (`:focus-visible`) sur tout élément interactif.
- **Do** respecter `prefers-reduced-motion: reduce` pour toute animation ajoutée.

### Don't:
- **Don't** imposer un thème sombre par défaut ou le déduire du système d'exploitation — c'est une préférence personnelle que l'utilisateur active lui-même (voir § Thème sombre) ; le clair reste le défaut de la plateforme et le seul thème des pages publiques et des documents imprimés.
- **Don't** laisser une extension d'assombrissement générique (Dark Reader) s'appliquer par-dessus notre propre thème sombre (verrou `darkreader-lock` toujours actif) — elle effacerait les couleurs d'état (payée, crédit, annulée) et créerait un double assombrissement.
- **Don't** coder en dur une couleur de fond/texte « papier » (`#fff`, `#F4F6F3`…) : toujours `var(--surface)`/`var(--papier)`/`var(--texte)` etc., pour que le thème sombre les recalcule correctement — sauf sur les pages publiques et les documents imprimés/prévisualisés (reçus, tickets, étiquettes), volontairement toujours clairs.
- **Don't** utiliser le glassmorphism, le flou décoratif ou tout effet « tableau de bord financier » froid.
- **Don't** charger une police, une icône ou un script depuis un CDN externe — tout est auto-hébergé (`public/vendor`).
- **Don't** coder en dur le bleu Bootstrap par défaut pour une action principale ou un badge — toujours la couleur de marque.
- **Don't** laisser un tableau déborder horizontalement en silence sur petit écran — convertir en cartes (`en-cartes`) ou replier les colonnes secondaires.
