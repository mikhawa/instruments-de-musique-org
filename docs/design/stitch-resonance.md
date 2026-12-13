# Charte Stitch « Résonance » (copie brute)

Copie versionnée des deux chartes du projet Google Stitch « instruments-de-musique.net » (id `17688454438812429589`, serveur MCP `stitch`).

- **Relevé :** 2026-12-13 (`list_design_systems`, champ `manifestJson` → `designMd`). Texte recopié **tel quel**, titres décalés d'un niveau ; seul le front matter YAML a été retiré.
- **Ne pas modifier à la main.** Pour mettre à jour : relire Stitch, remplacer les sections 2 et 3, mettre à jour la date ci-dessus et l'inventaire (§1), puis reporter les différences dans `docs/design/charte.md`.
- **Document de référence pour le projet :** `docs/design/charte.md` (règles retenues, accessibilité, écarts tranchés). En cas de désaccord entre les deux, c'est la charte qui fait foi.
- Les planches de composants (`components/*.html`) et le HTML des écrans ne sont pas recopiés : Tailwind, polices et icônes par CDN, textes d'exemple.

## 1. Inventaire des écrans (28 écrans, 2 chartes)

Identifiants d'écran à passer à `get_screen` sous la forme `projects/17688454438812429589/screens/<id>`.

| Écran | Bureau (1280 px) | Mobile (390 px) | Bureau sombre |
|---|---|---|---|
| Accueil | `node_7993028092181244963` | `node_9219932895870684189` | `node_1340582011513953816` |
| Atlas & Encyclopédie | `node_9058518903612959172` | `node_17241887000292895679` | `node_3247288117705764249` |
| Fiche Instrument | `node_3701102162703695378` | `node_14050884390589481425` | `node_17662047367746708607` |
| Catalogue | `node_10220073992426330869` | `node_12953331161112837421` | `node_11604785030359471589` |
| Fiche Produit | `node_4376901005224882458` | `node_10700669352278798990` | `node_15716369971666985788` |
| Panier et tunnel d'achat | `node_15904691542101130059` | `node_13969543643584549241` | `node_18280069584861798919` |
| Compte Client | `node_10220073992426328282` | `node_11263026357256679523` | `node_1752247173063141250` |
| Connexion & Inscription | `node_6445104802022694179` | `node_4062832640077157026` | `node_7648187684948886005` |
| Pages d'erreur | `node_6526150001590407125` | `node_5109912255644007349` | `node_9694008089330801776` |

Chartes (instances de design system) : « Résonance — Design System » (`node_3995849380318503541`) et « Résonance — Design System (Mode Sombre) » (`node_11410661017417790901`).

## 2. « Résonance — Design System » (thème clair)

### Overview

**Résonance** est une maison d'édition organologique et une boutique spécialisée dédiée aux instruments de musique du monde entier. L'expérience UI propose un **mode clair de galerie par défaut** accompagné d'un **mode sombre nocturne** : sobre, feutré, érudit mais accessible, où la photographie d'objet et le récit sonore occupent le devant de la scène.

Le style repose sur un **minimalisme de galerie** : de larges respirations, des filets fins à faible contraste plutôt que des ombres lourdes, des coins nets (`2px` à `4px`) et une hiérarchie typographique marquée entre un serif éditorial classique (**Playfair Display**) et une sans-serif géométrique lisible (**Raleway**).

### Colors

La palette s'adapte entre le mode clair (sarcelle profond `#003B43` et corail terre cuite `#9E4129` sur fond crayeux `#F8F9FA`) et le mode sombre (sarcelle lumineux `#9ACFDA` et corail doux `#FFB4A1` sur noir minéral `#111414`), avec des photographies de studio assorties à chaque ambiance.

- **Primary :** Actions principales, liens de navigation actifs, en-têtes d'ancrage.
- **Secondary / Accent :** Badges éditoriaux, indicateurs d'écoute audio, points d'attention marchands.
- **Surfaces :** Hiérarchie tonale douce (`surface` -> `surface-container-low` -> `surface-container`) sans recours aux ombres portées.

```yaml
colors:
  accent: "#D46A4E"
  light:
    primary: "#003B43"
    on-primary: "#FFFFFF"
    primary-container: "#1A535C"
    on-primary-container: "#90C5CF"
    secondary: "#9E4129"
    on-secondary: "#FFFFFF"
    secondary-container: "#FF8B6D"
    on-secondary-container: "#75230D"
    tertiary: "#4F2D0A"
    on-tertiary: "#FFFFFF"
    tertiary-container: "#6A431F"
    on-tertiary-container: "#E8B184"
    error: "#BA1A1A"
    on-error: "#FFFFFF"
    error-container: "#FFDAD6"
    on-error-container: "#93000A"
    background: "#F8F9FA"
    on-background: "#191C1D"
    surface: "#F8F9FA"
    surface-dim: "#D9DADA"
    surface-bright: "#F8F9FA"
    surface-container-lowest: "#FFFFFF"
    surface-container-low: "#F3F4F4"
    surface-container: "#EDEEEE"
    surface-container-high: "#E7E8E9"
    surface-container-highest: "#E1E3E3"
    on-surface: "#191C1D"
    surface-variant: "#DCE4E6"
    on-surface-variant: "#40484A"
    outline: "#70797A"
    outline-variant: "#C0C8CA"
    inverse-surface: "#2E3131"
    inverse-on-surface: "#F0F1F1"
    inverse-primary: "#9ACFDA"
  dark:
    primary: "#9ACFDA"
    on-primary: "#00363D"
    primary-container: "#1A535C"
    on-primary-container: "#90C5CF"
    secondary: "#FFB4A1"
    on-secondary: "#601401"
    secondary-container: "#822D16"
    on-secondary-container: "#FFA087"
    tertiary: "#F3BB8D"
    on-tertiary: "#4A2806"
    tertiary-container: "#6A431F"
    on-tertiary-container: "#E8B184"
    error: "#FFB4AB"
    on-error: "#690005"
    error-container: "#93000A"
    on-error-container: "#FFDAD6"
    background: "#111414"
    on-background: "#E1E3E3"
    surface: "#111414"
    surface-dim: "#111414"
    surface-bright: "#373A3A"
    surface-container-lowest: "#0C0F0F"
    surface-container-low: "#191C1D"
    surface-container: "#1D2021"
    surface-container-high: "#282A2B"
    surface-container-highest: "#333536"
    on-surface: "#E1E3E3"
    surface-variant: "#40484A"
    on-surface-variant: "#C0C8CA"
    outline: "#8A9294"
    outline-variant: "#40484A"
    inverse-surface: "#E1E3E3"
    inverse-on-surface: "#2E3131"
    inverse-primary: "#30666F"
```

### Typography

La typographie associe **Playfair Display** pour les grands titres éditoriaux et les noms d'instruments, **Raleway** pour l'interface, les descriptions et la navigation, et **Red Hat Mono** pour les prix, les références organologiques, les coordonnées géographiques et les durées audio. Tout niveau dépassant `32px` possède son équivalent `-mobile` pour garantir la lisibilité sur smartphone (`390px`).

```yaml
typography:
  display-lg:
    fontFamily: "Playfair Display"
    fontSize: 56px
    fontWeight: 600
    lineHeight: 62px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Playfair Display"
    fontSize: 32px
    fontWeight: 600
    lineHeight: 38px
    letterSpacing: -0.25px
  display-md:
    fontFamily: "Playfair Display"
    fontSize: 40px
    fontWeight: 500
    lineHeight: 46px
    letterSpacing: -0.25px
  display-md-mobile:
    fontFamily: "Playfair Display"
    fontSize: 28px
    fontWeight: 500
    lineHeight: 34px
    letterSpacing: -0.2px
  headline-lg:
    fontFamily: "Playfair Display"
    fontSize: 32px
    fontWeight: 500
    lineHeight: 38px
    letterSpacing: -0.2px
  headline-md:
    fontFamily: "Playfair Display"
    fontSize: 24px
    fontWeight: 500
    lineHeight: 30px
    letterSpacing: 0px
  headline-sm:
    fontFamily: "Raleway"
    fontSize: 18px
    fontWeight: 600
    lineHeight: 24px
    letterSpacing: 0px
  body-lg:
    fontFamily: "Raleway"
    fontSize: 17px
    fontWeight: 400
    lineHeight: 26px
    letterSpacing: 0px
  body-md:
    fontFamily: "Raleway"
    fontSize: 15px
    fontWeight: 400
    lineHeight: 22px
    letterSpacing: 0.1px
  body-sm:
    fontFamily: "Raleway"
    fontSize: 13px
    fontWeight: 400
    lineHeight: 18px
    letterSpacing: 0.15px
  label-lg:
    fontFamily: "Raleway"
    fontSize: 14px
    fontWeight: 600
    lineHeight: 20px
    letterSpacing: 0.25px
  label-md:
    fontFamily: "Raleway"
    fontSize: 12px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.4px
  label-sm:
    fontFamily: "Red Hat Mono"
    fontSize: 11px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0.5px
  mono-md:
    fontFamily: "Red Hat Mono"
    fontSize: 14px
    fontWeight: 500
    lineHeight: 20px
    letterSpacing: 0px
```

### Layout & Spacing

Sur ordinateur (`1280px`), la mise en page suit une **grille fixe centrée** (`max-width: 1280px`, 12 colonnes, gouttières `24px`, marges latérales `40px`). Sur mobile (`390px`), elle bascule vers une **grille fluide à 4 colonnes** avec marges de `16px` et gouttières de `16px`. Le rythme vertical s'appuie sur un pas de `8px`.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 16px
  gutter-lg: 24px
  gutter-xl: 32px
  section: 64px
  page-margin: 24px
```

### Elevation & Depth

L'élévation suit une stratégie de **galerie plate à filets fins** (*Low-contrast outlines & Tonal layers*). Aucune ombre portée lourde n'est utilisée. Les cartes, fiches produits et encarts éditoriaux se distinguent par un fond `surface-container-lowest` (`#FFFFFF`) posé sur `surface` (`#F8F9FA`) et souligné par une bordure `1px` en `outline-variant` (`#C0C8CA`). Au survol, la bordure passe en `primary` ou `outline` sans déplacement brusque.

### Shapes

La géométrie privilégie des **coins nets de galerie** (`2px` à `4px`) pour les photographies, cartes et boutons rectangulaires, afin de renforcer l'allure muséale et intemporelle. Les étiquettes de filtres ou lecteurs audio compacts peuvent adopter un rayon complet (`9999px`).

```yaml
rounded:
  sm: 2px
  DEFAULT: 4px
  md: 6px
  lg: 8px
  xl: 12px
  full: 9999px
```

### Motion & Micro-interaction

Le mouvement est feutré et précis, à l'image d'un geste de luthier. Les transitions d'état (boutons, liens, filtres) répondent en `120ms`, tandis que les tiroirs ou panneaux d'écoute se déploient en `240ms` avec une décélération nette. Seules les propriétés `opacity`, `transform` et les couleurs sont animées.

```yaml
motion:
  state-change:
    duration: 120ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 240ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 160ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
```

### Voice & Content Strategy

- **Ton éditorial :** Érudit, chaleureux et concret — jamais pompeux ni publicitaire. On parle de bois d'épicéa, de boyaux filés, de résonance sympathique et de gestes de luthiers, plutôt que de slogans marketing.
- **Casse :** Casse de phrase (*Sentence case*) pour tous les titres, boutons et étiquettes de navigation. Les métadonnées techniques (famille, origine, prix) utilisent `Red Hat Mono` avec `tabular-nums`.
- **Libellés d'action :** Verbes d'action précis (*« Explorer l'atlas »*, *« Écouter un extrait »*, *« Ajouter au panier »*, *« Lire la fiche »*).
- **Prix et mesures :** Format français avec espace insécable avant le symbole monétaire (`1 280 €`) et unités métriques ou acoustiques exactes.

### Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Chip** → `@components/chip.html` — `chip-action`, `chip-input`, `chip-with-icon`
- **Typography** → `@components/typography.html` — `typography-display`, `typography-body`, `typography-label`

## 3. « Résonance — Design System (Mode Sombre) »

### Overview

**Résonance (Mode Sombre)** est la déclinaison nocturne du système de design de l'encyclopédie et boutique d'instruments du monde. L'ambiance évoque une salle de concert feutrée et un atelier sous éclairage directionnel : des surfaces minérales profondes (`#111414`, `#0C0F0F`), des filets discrets et des contrastes doux qui reposent le regard tout en mettant en valeur les bois vernis, les cuivres et les bronzes.

### Colors

La palette inverse la hiérarchie lumineuse au profit de noirs minéraux profonds (jamais `#000000` pur afin d'éviter le halo sur les textes clairs). Le **sarcelle lumineux** (`#9ACFDA`) porte les actions principales et le **corail doux** (`#FFB4A1`) souligne les repères organologiques et les extraits sonores.

- **Primary :** Actions principales, liens de navigation actifs, boutons d'exploration.
- **Secondary / Accent :** Étiquettes géographiques, indicateurs d'écoute audio et accents chaleureux.
- **Surfaces :** Empilement tonal sombre (`surface` `#111414` -> `surface-container-low` `#191C1D` -> `surface-container` `#1D2021`).

```yaml
colors:
  accent: "#FFB4A1"
  primary: "#9ACFDA"
  on-primary: "#00363D"
  primary-container: "#1A535C"
  on-primary-container: "#90C5CF"
  secondary: "#FFB4A1"
  on-secondary: "#601401"
  secondary-container: "#822D16"
  on-secondary-container: "#FFA087"
  tertiary: "#F3BB8D"
  on-tertiary: "#4A2806"
  tertiary-container: "#6A431F"
  on-tertiary-container: "#E8B184"
  error: "#FFB4AB"
  on-error: "#690005"
  error-container: "#93000A"
  on-error-container: "#FFDAD6"
  background: "#111414"
  on-background: "#E1E3E3"
  surface: "#111414"
  surface-dim: "#111414"
  surface-bright: "#373A3A"
  surface-container-lowest: "#0C0F0F"
  surface-container-low: "#191C1D"
  surface-container: "#1D2021"
  surface-container-high: "#282A2B"
  surface-container-highest: "#333536"
  on-surface: "#E1E3E3"
  surface-variant: "#40484A"
  on-surface-variant: "#C0C8CA"
  outline: "#8A9294"
  outline-variant: "#40484A"
  inverse-surface: "#E1E3E3"
  inverse-on-surface: "#2E3131"
  inverse-primary: "#30666F"
```

### Typography

La typographie reste identique au système principal : **Playfair Display** pour les grands titres éditoriaux, **Raleway** pour l'interface et la lecture, et **Red Hat Mono** pour les prix, coordonnées et durées audio.

```yaml
typography:
  display-lg:
    fontFamily: "Playfair Display"
    fontSize: 56px
    fontWeight: 600
    lineHeight: 62px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Playfair Display"
    fontSize: 32px
    fontWeight: 600
    lineHeight: 38px
    letterSpacing: -0.25px
  display-md:
    fontFamily: "Playfair Display"
    fontSize: 40px
    fontWeight: 500
    lineHeight: 46px
    letterSpacing: -0.25px
  display-md-mobile:
    fontFamily: "Playfair Display"
    fontSize: 28px
    fontWeight: 500
    lineHeight: 34px
    letterSpacing: -0.2px
  headline-lg:
    fontFamily: "Playfair Display"
    fontSize: 32px
    fontWeight: 500
    lineHeight: 38px
    letterSpacing: -0.2px
  headline-md:
    fontFamily: "Playfair Display"
    fontSize: 24px
    fontWeight: 500
    lineHeight: 30px
    letterSpacing: 0px
  headline-sm:
    fontFamily: "Raleway"
    fontSize: 18px
    fontWeight: 600
    lineHeight: 24px
    letterSpacing: 0px
  body-lg:
    fontFamily: "Raleway"
    fontSize: 17px
    fontWeight: 400
    lineHeight: 26px
    letterSpacing: 0px
  body-md:
    fontFamily: "Raleway"
    fontSize: 15px
    fontWeight: 400
    lineHeight: 22px
    letterSpacing: 0.1px
  body-sm:
    fontFamily: "Raleway"
    fontSize: 13px
    fontWeight: 400
    lineHeight: 18px
    letterSpacing: 0.15px
  label-lg:
    fontFamily: "Raleway"
    fontSize: 14px
    fontWeight: 600
    lineHeight: 20px
    letterSpacing: 0.25px
  label-md:
    fontFamily: "Raleway"
    fontSize: 12px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.4px
  label-sm:
    fontFamily: "Red Hat Mono"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0.5px
  mono-md:
    fontFamily: "Red Hat Mono"
    fontSize: 14px
    fontWeight: 500
    lineHeight: 20px
    letterSpacing: 0px
```

### Layout & Spacing

Grille fixe centrée (`max-width: 1280px`, 12 colonnes) sur ordinateur et grille fluide à 4 colonnes sur mobile, rythmée sur un pas de `8px`.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 16px
  gutter-lg: 24px
  gutter-xl: 32px
  section: 64px
  page-margin: 24px
```

### Elevation & Depth

Sur fond sombre, la hiérarchie s'appuie sur le contraste tonal entre `surface` (`#111414`), `surface-container-lowest` (`#0C0F0F`) et `surface-container-low` (`#191C1D`), souligné par des filets `1px` en `outline-variant` (`#40484A`), sans ombres portées ni lueurs néon.

### Shapes

Coins nets de galerie (`2px` à `4px`) pour les photographies et cartes, et pilules `9999px` pour les puces d'écoute et de filtrage.

```yaml
rounded:
  sm: 2px
  DEFAULT: 4px
  md: 6px
  lg: 8px
  xl: 12px
  full: 9999px
```

### Motion & Micro-interaction

Transitions feutrées et précises (`120ms` pour les états locaux, `240ms` pour l'ouverture de panneaux).

```yaml
motion:
  state-change:
    duration: 120ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 240ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 160ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
```

### Voice & Content Strategy

Ton éditorial érudit, chaleureux et concret, casse de phrase (*Sentence case*), verbes d'action précis et valeurs numériques en chasse fixe (`tabular-nums`).

### Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Chip** → `@components/chip.html` — `chip-action`, `chip-input`, `chip-with-icon`
- **Typography** → `@components/typography.html` — `typography-display`, `typography-body`, `typography-label`
