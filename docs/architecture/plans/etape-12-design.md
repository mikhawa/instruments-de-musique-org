# Plan — Étape 12 : design du site public (charte « Résonance », thèmes clair / sombre)

- **Décisions :** [ADR 0006](../decisions/0006-design-css-themes.md) (et ADR 0001 à 0005 pour les invariants métier).
- **Règles visuelles :** [`docs/design/charte.md`](../../design/charte.md) fait foi (jetons §2 à §5, composants §6, contrastes §8, écarts tranchés §9). [`docs/design/stitch-resonance.md`](../../design/stitch-resonance.md) et les écrans Stitch (serveur MCP `stitch`, projet `17688454438812429589`) servent de **référence visuelle seulement** : aucun HTML, aucune classe Tailwind, aucun texte d'exemple n'est copié.
- **Enchaînement :**

  | Lot | Agent | Objet |
  |---|---|---|
  | 1 | `dev-symfony` | Jetons CSS par thème, polices WOFF2 auto-hébergées, base typographique, conteneur et marges 16 / 24 / 40 |
  | 2 | `dev-symfony` | Thème par cookie : extension Twig à liste blanche, `data-theme` sur `<html>`, contrôleur Stimulus de bascule |
  | 3 | `dev-symfony` | Layout `base.html.twig` : en-tête, pied de page, lien d'évitement, messages flash centralisés, icônes SVG, layout minimal |
  | 4 | `dev-symfony` | Composants CSS (boutons, cartes, puces, pastilles, fiche technique) et thème de formulaire Twig unique |
  | 5 | `dev-symfony` | Pages éditoriales : accueil (atlas), famille, instrument |
  | 6 | `dev-symfony` | Catalogue, fiche produit, bouton Live « Ajouter au panier » |
  | 7 | `dev-symfony` | Panier Live, tunnel de commande, paiement factice |
  | 8 | `dev-symfony` | Compte client, connexion, inscription |
  | 9 | `dev-symfony` | Pages d'erreur 404 / 403 / 500 |
  | 10 | `dev-symfony` | Passe transverse : responsive, accessibilité, images (`srcset`) |
  | 11 | `dev-symfony` | Emails (clair) et harmonisation légère d'EasyAdmin |
  | 12 | `testeur` | Tests complémentaires et d'architecture |
  | 13 | `auditeur-securite` | Audit (ressources externes, cookie, XSS, en-têtes) |
  | 14 | `verificateur` | Vérification complète |
  | 15 | `redacteur-docs` | Documentation |

- **Pourquoi cet ordre :**
  - les **jetons** (lot 1) sont la dépendance de tout le reste : aucun composant ne doit contenir de valeur en dur, ils doivent donc exister d'abord ;
  - le **thème** (lot 2) vient tout de suite après : chaque lot suivant se contrôle visuellement dans les deux thèmes, et le mécanisme (cookie → `<html>`) est indépendant des pages, donc testable seul ;
  - le **layout** (lot 3) est hérité par toutes les pages ; le faire avant elles évite de reprendre chaque page deux fois ;
  - les **composants et le thème de formulaire** (lot 4) sont partagés par les pages ; les pages (lots 5 à 9) ne font plus qu'assembler ;
  - les **pages** vont du plus simple (lecture seule, éditorial) au plus sensible (Live, tunnel, paiement, compte), puis aux erreurs, qui demandent un layout sans Doctrine ;
  - la **passe transverse** (lot 10) vérifie l'ensemble une fois toutes les pages en place, car le responsive et les contrastes se jugent page par page mais se corrigent dans les feuilles partagées ;
  - **emails et admin** (lot 11) sont hors du site public et indépendants : en fin de chaîne, ils ne bloquent rien ;
  - puis tests, audit, vérification, documentation, comme aux étapes 10 et 11.
- **Hors périmètre :**
  - toute modification du métier : entités, migrations, workflow `order_process` et ses événements, `PaymentGatewayInterface`, calculs (TVA, port, totaux) ;
  - contenus des maquettes **sans équivalent** dans le modèle (charte §6.6, dernier paragraphe) : extraits audio et lecteur, choix d'accordage et d'étui, « fiches sauvegardées », diapason de référence, certificats PDF, « Continuer en tant que… », lien « Mot de passe oublié » (fonction absente, point ouvert de l'authentification) ;
  - recherche, tri et filtres du catalogue (absents de l'application aujourd'hui ; les maquettes en montrent) ;
  - nouvelle page d'index des familles (voir Questions ouvertes) ;
  - traduction, page de confidentialité et mentions légales (seul l'emplacement des liens est prévu) ;
  - restyle complet d'EasyAdmin ;
  - en-têtes HTTP de sécurité (CSP, `X-Frame-Options`, `nosniff`) : rappelés à l'audit, traités à l'étape 13.
- **Prérequis :** ADR 0006 accepté ; écarts Stitch tranchés (charte §9). Les questions ouvertes (fin du document) ne bloquent aucun lot : le plan applique une proposition par défaut, signalée.

## 0. Existant et règles transverses

### 0.1 Inventaire de départ (relevé le 2026-12-13)

- **Styles :** `assets/styles/app.css` (≈ 60 lignes, quatre variables `--couleur-*`, police système) importé par `assets/app.js` ; `assets/styles/admin.css` (masque les pièces jointes Trix) importé par `assets/admin.js`.
- **JavaScript :** `importmap.php` (entrées `app`, `admin`, Stimulus 3.2.2, StimulusBundle, Turbo 8.0.23, Live Component). `assets/controllers.json` active `live` et `turbo-core` : **Turbo Drive est actif** (navigation sans rechargement complet). Contrôleurs locaux : `csrf_protection_controller.js`, `hello_controller.js` (exemple du squelette, à supprimer au lot 2).
- **Layout :** `templates/base.html.twig` — favicon émoji, `importmap('app')`, en-tête (titre texte, `nav.main-nav` avec `<twig:Menu slug="principal" />`, `<twig:CartCounter />`, `nav.account-nav` : Administration / Mon compte / Déconnexion ou Connexion / Inscription), `<main class="container">`, pied de page d'une ligne. Pas de lien d'évitement, pas de bouton de thème.
- **Composants Twig :** `Menu` (`src/Twig/Components/Menu.php`, gabarit `ul.menu`), `CartCounter` (`a.cart-link`, « Panier (n) »), Live `CartLive` et `AddToCartButton` (`src/Twig/Components/*Component.php`).
- **Pages :** `home/index`, `family/show`, `instrument/show`, `product/index` + `product/_list`, `product/show`, `cart/index`, `checkout/addresses`, `checkout/review`, `payment/show`, `payment/fake_gateway`, `payment/_fake_banner`, `account/index`, `account/delete`, `account/addresses/{index,form}`, `account/orders/{index,show,_cancel_form}`, `security/{login,register,register_limite}`, `partials/_image` (Liip `thumb_medium` par défaut, `loading="lazy"`).
- **Messages flash :** rendus **page par page** (dix gabarits), avec des correspondances de classes différentes (`alert-danger` ou `alert-error` pour `error`, `alert-info`, `alert-success`, `alert-warning`).
- **Absents :** pages d'erreur (`templates/bundles/TwigBundle/Exception/`), thème de formulaire (`form_themes` non configuré), polices, icônes, page d'index des familles (l'accueil liste les familles).
- **Images :** filtres Liip `thumb_small` (150 × 150) et `thumb_medium` (400 × 300).
- **Emails :** `emails/order_confirmation.{html,txt}.twig`, `emails/order_shipped.{html,txt}.twig`.

### 0.2 Sélecteurs utilisés par les tests existants (à préserver ou à adapter dans le même lot)

Les tests fonctionnels s'appuient sur des classes et des structures. Toute page restylée **garde** ces points d'accroche, ou le lot qui les change met les tests à jour dans le même commit :

- en-tête : `nav.main-nav` (et `nav.main-nav ul`, `nav.main-nav li a`, `nav.main-nav a[href=…]`), `a.cart-link`, `a[href^="/deconnexion"]` ; famille : `nav.sub-nav` ;
- flashes : `.alert`, `.alert-success`, `.alert-info`, `.alert-warning`, `.alert-danger`, `.alert-error` ;
- panier : `.cart`, `.cart-table`, `.cart-totals`, `.cart-qty`, `.cart a[href="/commande"]`, `.add-to-cart`, `[data-live-action-param="add"]` ;
- compte : `.address-list`, `.page-actions`, `form[action$="/annuler"]`, `form .action-annuler`, `form[action$="/paiement"] button`, `a[href$="/paiement"]` ;
- génériques : `h1`, `main`, `body` (textes), `form input[name="_token"]`.

Pour la liste exacte : `grep -rhoE "assertSelector[A-Za-z]*\([^,]+|filter\('[^']+'\)" tests/Functional`.

### 0.3 Invariants à préserver

- **Aucun changement métier** (ADR 0006 §10) : ni entité, ni migration, ni transition, ni service de domaine. Si un lot semble en demander un, il s'arrête et le signale.
- **Montants** affichés par le filtre `money` uniquement ; aucun calcul dans Twig ni en JavaScript.
- **`OrderItem` reste un snapshot** : récapitulatifs et détail de commande lisent `productName`, `productImage` et les montants figés, jamais `item.product.*`.
- **Menus** : toujours par le composant `Menu`, jamais de lien de navigation codé en dur (les liens de compte et le panier, hors menus éditoriaux, restent dans le layout).
- **Panier** : `CartLiveComponent` et `AddToCartButtonComponent` gardent leurs propriétés, actions (`data-live-action-param`) et classes racines ; seul leur gabarit change. Aucun `fetch()` manuel.
- **CSRF** : formulaires et boutons POST existants inchangés dans leur mécanisme (`CsrfProtectedTrait`, jetons de formulaire) ; un restyle ne retire jamais un champ `_token`.
- **Contenus riches** : toujours `|sanitize_html` ; jamais de `|raw` sur un contenu non nettoyé. Les SVG d'icônes sont des fichiers du dépôt, pas des contenus saisis.
- **Aucune ressource externe** : ni CDN, ni Google Fonts, ni Material Symbols, ni image distante.
- **CSS** : uniquement des variables de la charte dans les composants (pas d'hexadécimal hors du fichier de jetons) ; tailles en `rem` ; mobile d'abord ; points de rupture 768 px et 1280 px.
- **Accessibilité** : un `h1` par page, focus visible, `aria-current="page"` sur le lien actif, états non portés par la seule couleur.
- **Qualité** : `declare(strict_types=1);`, PHPStan niveau 8 sans baseline, php-cs-fixer, `lint:twig`, textes en français.

### 0.4 Tests : exécutions ciblées

La suite complète dure environ 30 minutes : **une seule exécution complète**, au lot 14. Chaque lot lance ses propres tests et les tests fonctionnels des pages qu'il touche :

```
docker compose exec php php bin/phpunit tests/Unit
docker compose exec php php bin/phpunit tests/Functional/FrontPublicTest.php
docker compose exec php php bin/phpunit --filter <NomDuTest>
docker compose exec php php bin/console lint:twig templates/
```

**Jamais deux `bin/phpunit` en même temps** (Foundry recrée `app_test`). Pour un long passage, rediriger la sortie dans le conteneur (`> /tmp/x.log 2>&1`).

### 0.5 Contrôle visuel

Chaque lot qui touche une page se termine par un contrôle visuel sur `http://localhost:8000`, **dans les deux thèmes** (cookie `theme=light` / `theme=dark`, et sans cookie avec le système en clair puis en sombre), en largeur mobile (390 px), tablette (768 px) et bureau (1280 px), comparé à l'écran Stitch correspondant. Le compte rendu du lot liste les écarts volontaires.

---

## Lot 1 — Jetons, polices, base (`dev-symfony`)

### 1.1 Fichiers

| Fichier | Statut |
|---|---|
| `assets/styles/tokens.css` | créé : variables par thème (couleurs §2.2, typographie §3, espacements §4, rayons §5.1, mouvement §5.3) |
| `assets/styles/fonts.css` | créé : `@font-face` des trois familles |
| `assets/styles/base.css` | créé : remise à zéro légère, typographie de base, liens, focus, `prefers-reduced-motion` |
| `assets/styles/layout.css` | créé : conteneur `max-width: 1280px`, marges 16 / 24 / 40, grilles de base |
| `assets/styles/app.css` | modifié : devient le point d'entrée qui importe les feuilles dans l'ordre (`@import` relatifs, résolus et versionnés par AssetMapper) ; les anciennes règles `--couleur-*` disparaissent |
| `assets/fonts/playfair-display/*.woff2`, `assets/fonts/raleway/*.woff2`, `assets/fonts/red-hat-mono/*.woff2` | créés |
| `assets/fonts/*/OFL.txt` | créés (licence SIL OFL de chaque famille) |

L'organisation en couches (`@layer tokens, base, layout, components, pages;` dans `app.css`) est recommandée : elle rend l'ordre de priorité explicite sans surenchère de spécificité.

### 1.2 Jetons

- Un `--color-<jeton>` par ligne du tableau 2.2 de la charte, dans `:root, :root[data-theme="light"]` puis `:root[data-theme="dark"]`, et dans `@media (prefers-color-scheme: dark) { :root:not([data-theme]) { … } }` (charte §2.3). `color-scheme: light` / `dark` dans chaque bloc.
- Les valeurs sombres sont écrites deux fois (bloc explicite et bloc média) : CSS ne permet pas de les partager sans préprocesseur. Le lot 12 ajoute un test qui vérifie que les deux blocs déclarent les mêmes variables avec les mêmes valeurs.
- Typographie : `--font-headline`, `--font-body`, `--font-mono` avec piles de secours (charte §3.1) ; tailles des niveaux §3.2 en `rem` ; variantes `-mobile` remplacées à partir de 768 px.
- Espacements `--space-xs` à `--space-section` ; `--space-page` vaut 16 px, puis 24 px (≥ 768 px), puis 40 px (≥ 1280 px).
- Rayons `--radius-sm` … `--radius-full` ; durées et courbes de mouvement ; aucune ombre (charte §5.2).

### 1.3 Polices

- Obtenir les WOFF2 **une fois**, au moment du développement (fichiers variables Google Fonts publiés sous OFL, par exemple via les paquets Fontsource téléchargés depuis leur dépôt ou google-webfonts-helper), sous-ensemble **latin** (couvre é, è, à, ç, œ, « », espace insécable). Les fichiers sont versionnés : **aucune requête vers un tiers à l'exécution**. Si le réseau du conteneur l'empêche, le lot s'arrête et demande les fichiers à l'humain.
- Graisses nécessaires : Playfair Display 500–600, Raleway 400–600, Red Hat Mono 500 (fichiers variables de préférence ; italique seulement si une page l'utilise).
- `font-display: swap` ; `unicode-range` du sous-ensemble ; chiffres en `tabular-nums` pour `--font-mono`.
- Préchargement (`<link rel="preload" as="font" crossorigin>`) de la seule police de texte, via `asset()`, au lot 3 si le gain est visible.

### 1.4 Critères d'acceptation

- `docker compose exec php php bin/console debug:asset-map | grep -E "fonts|styles"` liste les feuilles et les polices.
- Les pages existantes s'affichent avec les nouvelles polices et couleurs (sans régression de lisibilité) ; l'onglet réseau du navigateur ne montre aucune requête hors `localhost`.
- Aucune valeur hexadécimale hors de `tokens.css` (`grep -nE "#[0-9a-fA-F]{3,8}\b" assets/styles/*.css`).
- `tests/Functional` existants verts (aucun gabarit modifié).

---

## Lot 2 — Thème par cookie (`dev-symfony`)

### 2.1 Fichiers

| Fichier | Statut |
|---|---|
| `src/Design/Theme.php` | créé : `enum Theme: string { case Light = 'light'; case Dark = 'dark'; }` et constante `COOKIE_NAME = 'theme'` |
| `src/Twig/ThemeExtension.php` | créé : fonction Twig `theme(): ?string` |
| `templates/base.html.twig` | modifié : attribut `data-theme` sur `<html>` |
| `templates/partials/_theme_toggle.html.twig` | créé : bouton de bascule |
| `assets/controllers/theme_controller.js` | créé |
| `assets/controllers/hello_controller.js` | supprimé (exemple du squelette) |
| `tests/Unit/Design/ThemeTest.php` | créé |
| `tests/Functional/ThemeCookieTest.php` | créé |

### 2.2 Lecture serveur

- `ThemeExtension` reçoit `RequestStack` ; `theme()` lit `$request->cookies->get(Theme::COOKIE_NAME)`, n'accepte qu'une **chaîne**, et renvoie `Theme::tryFrom($valeur)?->value`, sinon `null` (pas de requête courante → `null`).
- Gabarit : `<html lang="fr"{% if theme() %} data-theme="{{ theme() }}"{% endif %}>` (ou une variable locale). La valeur écrite provient toujours de l'enum, jamais du cookie brut.
- Aucun script en ligne dans `<head>`.

### 2.3 Bascule côté client

- `theme_controller.js` (Stimulus, chargé automatiquement depuis `assets/controllers/`) :
  - `connect()` : calcule le thème effectif (`document.documentElement.dataset.theme`, sinon `matchMedia('(prefers-color-scheme: dark)')`), met à jour `aria-pressed` et le libellé, puis retire l'attribut `hidden` du bouton (le bouton reste masqué sans JavaScript) ;
  - `toggle()` : thème opposé → `document.documentElement.dataset.theme = …` ; `document.cookie = "theme=<valeur>; Path=/; Max-Age=31536000; SameSite=Lax" + ("https:" === location.protocol ? "; Secure" : "")` ; mise à jour de `aria-pressed` et du libellé ;
  - aucun `fetch()`, aucun `XMLHttpRequest`, aucune autre clé de cookie.
- Bouton : `<button type="button" class="btn-icon" data-controller="theme" data-action="theme#toggle" aria-pressed="…" hidden>` avec libellé accessible (« Thème sombre », état par `aria-pressed`) et icônes SVG soleil / lune (`aria-hidden="true"`) ; `aria-pressed` est rendu côté serveur selon `theme()` quand il est connu.
- **Turbo Drive** ne recopie pas les attributs de `<html>` : après une bascule, `data-theme` reste correct parce que le contrôleur l'a écrit et que le cookie fait foi au prochain rendu complet. Le bouton, dans `<body>`, est reconnecté à chaque visite Turbo et se resynchronise.

### 2.4 Tests livrés avec le lot

- `ThemeTest` (unitaire) : `light` et `dark` reconnus ; `''`, `'Dark'`, `'blue'`, `'dark"><script>'`, tableau → `null`.
- `ThemeCookieTest` (fonctionnel, sur `/` et une page de compte connecté) :
  - sans cookie → `html` sans attribut `data-theme` ;
  - `theme=light` → `data-theme="light"` ; `theme=dark` → `data-theme="dark"` ;
  - valeur forgée (`dark"><script>alert(1)</script>`, `DARK`, `sepia`) → pas d'attribut, et la valeur n'apparaît nulle part dans la réponse ;
  - le bouton porte `data-controller="theme"` et `aria-pressed`.
- Garde-fou ajouté dès ce lot dans `tests/Unit/Architecture/` : `assets/controllers/theme_controller.js` ne contient ni `fetch(` ni `XMLHttpRequest`.

### 2.5 Critères d'acceptation

- Bascule au clic et au clavier (Entrée, Espace), sans rechargement ; rechargement de page → même thème, sans flash ; suppression du cookie → retour au thème du système.
- Cookie visible dans les outils du navigateur avec `Path=/`, `SameSite=Lax`, durée d'un an.

---

## Lot 3 — Layout (`dev-symfony`)

### 3.1 Fichiers

| Fichier | Statut |
|---|---|
| `templates/base.html.twig` | modifié : structure complète |
| `templates/layout/_skeleton.html.twig` | créé : `<html>`, `<head>` (titre, méta, favicon, `importmap`), lien d'évitement ; étendu par `base.html.twig` et par le layout minimal |
| `templates/layout/minimal.html.twig` | créé : en-tête réduit (logo + lien d'accueil), **sans `Menu` ni aucune requête Doctrine** ; utilisé par les pages d'erreur (lot 9) |
| `templates/layout/_header.html.twig`, `templates/layout/_footer.html.twig` | créés |
| `templates/partials/_flashes.html.twig` | créé : tous les messages flash |
| `templates/partials/_icon.html.twig` (ou `symfony/ux-icons` en mode local) | créé : rendu d'une icône SVG du dépôt |
| `assets/icons/*.svg` | créés : panier, compte, soleil, lune, menu, flèche, loupe si utile |
| `assets/styles/header.css`, `assets/styles/footer.css` (ou dans `layout.css`) | créés |
| `src/Twig/Components/Menu.php` et `templates/components/Menu.html.twig` | modifiés : `aria-current="page"` sur l'entrée de la page courante |
| `templates/components/CartCounter.html.twig` | modifié : icône + compteur `tabular-nums`, libellé accessible ; garde `a.cart-link` et le texte « Panier » |
| les dix gabarits qui affichent des flashes | modifiés : la boucle locale est retirée **dans le même lot** (sinon double affichage) |

### 3.2 Contenu

- **En-tête** (charte §6.6) : collant, fond `surface`, filet bas `outline-variant` ; nom du site (voir Questions ouvertes : « Résonance » ou « Instruments de musique ») ; `nav.main-nav` avec `<twig:Menu slug="principal" />` ; `nav.account-nav` (liens existants conservés, dont `a[href^="/deconnexion"]`) ; bouton de thème (lot 2) ; `<twig:CartCounter />`.
- **Navigation mobile** : sous 768 px, le menu se replie derrière un bouton (`aria-expanded`, `aria-controls`) piloté par un petit contrôleur Stimulus, ou par `<details>` / `<summary>` sans JavaScript ; le choix appartient au lot, à condition que la navigation reste utilisable au clavier et sans JavaScript.
- **`aria-current`** : le composant `Menu` compare la cible de chaque entrée à la route courante (nom de route + slug pour famille / instrument ; chemin pour une URL libre) ; aucune requête supplémentaire.
- **Lien d'évitement** « Aller au contenu » en premier élément focalisable, vers `<main id="contenu" tabindex="-1">`.
- **Pied de page** : fond `surface-container-lowest`, filet haut, nom + phrase en `body-sm` ; emplacement pour mentions légales et confidentialité (liens absents tant que les pages n'existent pas).
- **Flashes** : `_flashes.html.twig` rendu une fois dans `base.html.twig`, en tête de `<main>` (le layout ne connaît pas le `h1` des pages). Correspondance des classes compatible avec tous les tests : `success` → `alert alert-success` ; `info` → `alert alert-info` ; `warning` → `alert alert-warning` ; `error` → `alert alert-danger alert-error` (les deux classes, car les tests utilisent l'une ou l'autre) ; `role="alert"` pour `error`, `role="status"` sinon. Les flashes restent échappés (jamais `|raw`).
- **Favicon** : SVG du dépôt à la place de l'émoji (dessin à fournir, voir Questions ouvertes ; à défaut, l'émoji actuel reste).

### 3.3 Tests livrés avec le lot

- `FrontPublicTest` (complété) : lien d'évitement présent et cible existante ; `aria-current="page"` sur l'entrée de menu de la famille affichée et sur aucune autre ; le menu principal reste produit par le composant (tests existants `nav.main-nav …` verts).
- Un test par type de flash (une page qui en émet) : classe et rôle attendus, message affiché **une seule fois**.
- Tous les tests de `tests/Functional` verts (exécution des fichiers touchés, puis du dossier).

### 3.4 Critères d'acceptation

- Aucune requête Doctrine depuis `layout/minimal.html.twig` (vérifié au lot 9).
- Le compteur du panier se met à jour comme avant (événements Live inchangés).

---

## Lot 4 — Composants CSS et thème de formulaire (`dev-symfony`)

### 4.1 Fichiers

| Fichier | Statut |
|---|---|
| `assets/styles/components/buttons.css`, `cards.css`, `chips.css`, `badges.css`, `forms.css`, `alerts.css`, `datalist.css` (fiche technique), `tables.css` | créés |
| `templates/form/theme.html.twig` | créé : thème de formulaire unique, étendant `form_div_layout.html.twig` |
| `config/packages/twig.yaml` | modifié : `form_themes: ['form/theme.html.twig']` |
| `templates/components/_status_badge.html.twig` (ou macro) | créé : pastille de statut de commande, un libellé par `OrderStatus` |

### 4.2 Règles

- **Boutons** (charte §6.1) : `.btn` (principal, `primary` / `on-primary`, survol opacité 0,9), `.btn-secondary`, `.btn-icon` (40 × 40, rond, `aria-label` obligatoire), `.btn-accent` (repères éditoriaux seulement), état `[disabled]` ; focus `:focus-visible` 2 px `primary` décalé de 2 px. « Ajouter au panier » = `.btn`.
- **Cartes** (§6.2) : `.card`, `.card-action`, `.card-interactive` (toute la carte est un `<a>`, survol bordure `primary`, sans déplacement), `.card-interactive-alt`. Aucune ombre.
- **Puces** (§6.3) et **pastilles de statut** (§6.6) : l'état se lit au texte, pas seulement à la couleur.
- **Alertes** : `.alert-*` avec fond de conteneur, icône et texte ; contraste AA dans les deux thèmes.
- **Tableaux** : panier et récapitulatifs ; en mobile, empilement lisible (`data-label` par cellule ou mise en liste), sans perdre `.cart-table`.
- **Thème de formulaire** :
  - libellé `label-md` au-dessus du champ ; champ sur fond `surface`, rayon 4 px, **bordure `outline`**, focus `primary` ;
  - erreurs en `error` sous le champ, avec un `id` stable, référencé par `aria-describedby` sur le champ (avec l'aide éventuelle), et `aria-invalid="true"` ;
  - champs requis signalés en texte, pas seulement par un astérisque ;
  - cases et boutons radio natifs ; options en cartes par `:has(:checked)` ;
  - le thème ne modifie **ni les noms de champs ni les jetons CSRF** ; aucun formulaire n'est rendu à la main champ par champ si `form_row` suffit.

### 4.3 Tests livrés avec le lot

- Test fonctionnel sur un formulaire existant en erreur (inscription ou adresse) : le champ en erreur porte `aria-invalid="true"` et un `aria-describedby` qui pointe vers l'élément du message.
- Tests fonctionnels des formulaires existants verts (`CarnetAdressesFonctionnelTest`, `AuthentificationTest`, `CheckoutFonctionnelTest`).
- `lint:twig` OK.

---

## Lot 5 — Pages éditoriales (`dev-symfony`)

- **Fichiers :** `templates/home/index.html.twig`, `templates/family/show.html.twig`, `templates/instrument/show.html.twig`, `templates/product/_list.html.twig` (si réutilisé par l'instrument), `assets/styles/pages/editorial.css`.
- **Accueil = atlas** (écrans « accueil » et « atlas / encyclopédie ») : en-tête éditorial (`display-lg`), présentation, grille de familles en `card-interactive` avec image `thumb_medium` 4:3 ; aucune donnée inventée (pas de chiffres de collection fictifs).
- **Famille** : présentation (`|sanitize_html`), menu de la famille (`nav.sub-nav`, composant `Menu`), grille d'instruments publiés ; fil d'Ariane Accueil › Famille (`nav aria-label="Fil d'Ariane"`, `aria-current="page"` sur le dernier élément).
- **Instrument** : titre, image, histoire (`|sanitize_html`), lien vers la famille, fiche technique (`dl`) **seulement avec les champs existants**, produits liés en cartes ; fil d'Ariane Accueil › Famille › Instrument.
- **Tests :** `FrontPublicTest` vert (404 pour un contenu non publié, entrées masquées) ; ajout : fil d'Ariane présent et correct sur famille et instrument.

## Lot 6 — Catalogue et fiche produit (`dev-symfony`)

- **Fichiers :** `templates/product/index.html.twig`, `templates/product/_list.html.twig`, `templates/product/show.html.twig`, `templates/components/AddToCartButton.html.twig`, `assets/styles/pages/catalog.css`.
- **Catalogue** : grille de cartes produit (charte §6.6 « Carte produit ») — image 4:3, instrument / famille en étiquette de métadonnées (capitales par `text-transform`), disponibilité (texte), titre `headline-md`, prix `mono-md` par `money`, bouton Live. Pas de recherche ni de tri (hors périmètre).
- **Fiche produit** : image, titre, prix TTC (`money`), disponibilité, description nettoyée, lien vers l'instrument s'il existe, bouton « Ajouter au panier » (`.btn` principal), bloc de réassurance **seulement avec des affirmations vraies** (paiement factice : aucune promesse de livraison ou de garantie non décidée).
- **`AddToCartButton`** : seul le gabarit change ; la racine garde `.add-to-cart`, l'action `data-live-action-param="add"`, le comportement en rupture de stock (bouton absent ou `disabled`, comme aujourd'hui).
- **Tests :** `CartFonctionnelTest` et `FrontPublicTest` verts ; aucun nouveau test fonctionnel requis si les sélecteurs sont conservés.

## Lot 7 — Panier, tunnel de commande, paiement factice (`dev-symfony`)

- **Fichiers :** `templates/cart/index.html.twig`, `templates/components/CartLive.html.twig`, `templates/checkout/addresses.html.twig`, `templates/checkout/review.html.twig`, `templates/payment/show.html.twig`, `templates/payment/fake_gateway.html.twig`, `templates/payment/_fake_banner.html.twig`, `assets/styles/pages/checkout.css`.
- **Panier** (`CartLive`) : tableau de lignes (miniature `thumb_small`, nom, quantité, sous-total) et encart des totaux ; classes `.cart`, `.cart-table`, `.cart-totals`, `.cart-qty`, actions Live et lien `a[href="/commande"]` conservés ; boutons de quantité en `.btn-icon` avec `aria-label` (« Retirer un exemplaire de … »).
- **Tunnel** : indicateur d'étapes (adresses → récapitulatif → paiement) en liste ordonnée avec `aria-current="step"` ; choix d'adresse en options-cartes (`input type="radio"` réels) ; récapitulatif lu depuis la commande en mémoire / figée (montants `money`, jamais recalculés).
- **Paiement factice** : la page garde ses trois actions et leurs formulaires POST + CSRF inchangés ; le bandeau « aucun débit réel » reste visible et contrasté dans les deux thèmes ; l'imitation de passerelle ne reprend aucun logo de banque réel.
- **Tests :** `CartFonctionnelTest`, `CheckoutFonctionnelTest`, `PaiementFacticeFonctionnelTest` verts ; `PaiementConcurrenceTest` non concerné.

## Lot 8 — Compte client, connexion, inscription (`dev-symfony`)

- **Fichiers :** `templates/account/index.html.twig`, `templates/account/delete.html.twig`, `templates/account/addresses/{index,form}.html.twig`, `templates/account/orders/{index,show,_cancel_form}.html.twig`, `templates/account/_nav.html.twig` (créé), `templates/security/{login,register,register_limite}.html.twig`, `assets/styles/pages/account.css`.
- **Compte** : navigation latérale = **liens vers des pages réelles** (Mon compte, Mes commandes, Mes adresses, Supprimer mon compte), l'actif en `aria-current="page"` ; aucune bascule d'onglets en JavaScript. Commandes en liste avec pastille de statut (lot 4) ; détail de commande lisant le snapshot `OrderItem` ; suivi d'expédition affiché comme aujourd'hui.
- **Connexion / inscription** : **deux routes distinctes** (`/connexion`, `/inscription`) ; le sélecteur à onglets des maquettes devient deux liens, l'actif en `aria-current="page"`. Pas de lien « Mot de passe oublié » ni « Continuer en tant que… ». Page `register_limite` stylée.
- **Suppression de compte** : bouton de confirmation clairement destructif (couleur `error` + texte explicite), CSRF inchangé.
- **Tests :** `AuthentificationTest`, `CarnetAdressesFonctionnelTest`, `CommandesClientFonctionnelTest`, `AnnulationCommandeFonctionnelTest`, `SuppressionCompteFonctionnelTest` verts ; ajout : `aria-current="page"` sur l'entrée active de la navigation du compte.

## Lot 9 — Pages d'erreur (`dev-symfony`)

- **Fichiers :** `templates/bundles/TwigBundle/Exception/error404.html.twig`, `error403.html.twig`, `error.html.twig` (500 et autres) ; `assets/styles/pages/error.css`.
- Toutes étendent `layout/minimal.html.twig` : **aucun composant `Menu`, aucun `CartCounter`, aucune requête Doctrine** (la 500 peut venir d'une base indisponible). Seul `theme()` (lecture du cookie) est appelé.
- Carte centrée (charte §6.6) : code en `display-lg` mono (`secondary` pour 404, `error` pour 500), titre, texte, deux boutons (accueil, catalogue) ; aucun détail technique, aucune trace.
- **Tests** (`tests/Integration/PagesErreurTest.php`) : rendu de chaque gabarit par le service `twig` avec `status_code` / `status_text` → contient le titre attendu, aucune exception ; garde-fou d'architecture : les gabarits d'erreur et `layout/minimal.html.twig` ne contiennent ni `twig:Menu`, ni `component(`, ni `CartCounter`. (La route d'aperçu `/_error/{code}` n'existe qu'en `dev` : contrôle visuel seulement.)

## Lot 10 — Passe transverse : responsive, accessibilité, images (`dev-symfony`)

- **Responsive** : chaque page en 390, 768 et 1280 px ; grilles 4 colonnes mobile → 12 colonnes à partir de 768 px ; aucun défilement horizontal ; zones tactiles ≥ 44 × 44 px pour les boutons icône.
- **Accessibilité** :
  - contrastes de chaque paire **réellement utilisée** vérifiés dans les deux thèmes (charte §8 ; toute nouvelle paire ajoutée au tableau de la charte) ;
  - focus visible partout, ordre de tabulation logique, pas de piège au clavier (menu mobile, bouton de thème) ;
  - `prefers-reduced-motion: reduce` → durées à 0 ;
  - textes alternatifs : nom de l'entité par défaut (`partials/_image`), `alt=""` pour une image purement décorative ;
  - hiérarchie de titres sans saut ; `lang="fr"`.
- **Images** : filtre Liip supplémentaire pour les cartes en haute densité (par exemple `card_4x3` 800 × 600) et `srcset` / `sizes` dans `partials/_image.html.twig` (paramètre facultatif, défaut inchangé) ; `loading="lazy"` sauf pour l'image principale d'une fiche ; `width` / `height` pour éviter les sauts de mise en page.
- **Fichiers :** `config/packages/liip_imagine.yaml`, `templates/partials/_image.html.twig`, feuilles CSS concernées.
- **Tests :** `FrontPublicTest` vert ; ajout : l'image d'une carte produit porte `srcset`, `width`, `height` et un `alt` non vide.

## Lot 11 — Emails et back-office (`dev-symfony`)

- **Emails** (`templates/emails/*.html.twig`) : **thème clair seulement** ; couleurs de la charte en styles en ligne (les clients de messagerie ignorent les variables CSS), polices de repli système (aucune police distante), largeur ≤ 600 px, contraste AA ; pas de `prefers-color-scheme`. Les versions texte restent inchangées hors libellés. Contexte de l'email inchangé (scalaire seulement). Après modification : `docker compose restart worker`, contrôle dans Mailpit.
- **EasyAdmin** (`assets/styles/admin.css`) : au plus la couleur principale (variables CSS d'EasyAdmin, par exemple `--color-primary` / couleur des liens) alignée sur `primary` de la charte, **dans ses deux modes** ; le mode sombre d'EasyAdmin est conservé ; le cookie de thème du site n'est pas lu par l'admin ; aucune police ajoutée.
- **Tests :** tests d'email existants verts (`LitLesEmailsEnFile`) ; `tests/Functional/Admin` verts.

## Lot 12 — Tests complémentaires et architecture (`testeur`)

- Relecture des tests livrés aux lots 2 à 11.
- `tests/Unit/Architecture/` (nouveau `DesignArchitectureTest.php`, outil analogue à `CodeSource` pour `templates/` et `assets/`, en excluant `assets/vendor/`) :
  - aucune occurrence de `fonts.googleapis.com`, `fonts.gstatic.com`, `Material Symbols`, `material-symbols`, `cdn.tailwindcss`, `tailwind`, `cdn.jsdelivr`, `unpkg.com` dans `templates/` et `assets/` ;
  - aucune URL `http://` ou `https://` dans les `src=` / `href=` de `<link>` / `<script>` des gabarits ;
  - aucun `fetch(` ni `XMLHttpRequest` dans `assets/controllers/` ;
  - aucune valeur hexadécimale de couleur dans `assets/styles/` hors de `tokens.css` ;
  - les blocs `:root[data-theme="dark"]` et `@media (prefers-color-scheme: dark)` de `tokens.css` déclarent les mêmes variables avec les mêmes valeurs ;
  - aucun `|raw` dans `templates/` hors des cas existants et justifiés (liste blanche explicite) ;
  - gabarits d'erreur et layout minimal sans `Menu` ni `CartCounter`.
- Exécutions ciblées, une à la fois : `tests/Unit`, `tests/Functional`.

## Lot 13 — Audit de sécurité (`auditeur-securite`)

- Ressources externes : aucune (inspection du HTML rendu de chaque page et des feuilles compilées par AssetMapper).
- Cookie de thème : liste blanche côté serveur, valeur jamais réfléchie, aucune donnée personnelle, attributs conformes ; absence de `HttpOnly` justifiée (ADR 0006).
- XSS : contenus riches toujours nettoyés ; libellés de menu, noms de produits, messages flash échappés ; SVG d'icônes statiques ; aucun `|raw` nouveau.
- Formulaires : jetons CSRF présents après le restyle ; aucun champ retiré ou renommé.
- Pages d'erreur : aucune fuite (trace, chemin, requête SQL) en `prod` ; 500 sans Doctrine.
- Préparation de la CSP (étape 13) : aucun script ni style en ligne ajouté par l'étape (les attributs `style=` des emails ne sont pas concernés) ; recenser ceux qui existent (Live, Turbo).
- Points ouverts à rappeler : en-têtes HTTP (`X-Frame-Options`, CSP, `nosniff`), exemption de consentement du cookie.

## Lot 14 — Vérification (`verificateur`)

```
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/console debug:asset-map
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
docker compose exec php php bin/phpunit
```

Contrôles de revue :

- aucune migration ajoutée, aucune entité ni service de domaine modifié (`git diff --stat main -- src/Entity src/Order src/Payment src/Pricing src/Shipping src/Inventory migrations` vide) ;
- aucun `float`, `|raw` nouveau, `fetch(`, ressource externe ;
- contrôle visuel des pages dans les deux thèmes, bureau et mobile (§0.5).

## Lot 15 — Documentation (`redacteur-docs`)

- `docs/design/charte.md` : variables réellement créées (noms définitifs), composants CSS et classes, thème de formulaire, règles d'usage, paires de contraste ajoutées.
- `docs/devops/docker-setup.md` : rien de neuf sauf polices dans `assets/fonts/` (aucun outil de build).
- La session principale met à jour CLAUDE.md (§2.2 : CSS simple, polices auto-hébergées ; §4.2 bis : `ThemeExtension`, `Theme`, thème de formulaire, layout minimal), PLAN.md (cases de l'étape 12) et `.claude/MEMORY.md`. Ce n'est pas le rôle d'un sous-agent.

---

## Alternatives écartées (résumé ; détail dans l'ADR 0006)

- Tailwind (CDN ou `symfonycasts/tailwind-bundle`), Sass : outils en plus, copie probable du HTML Stitch ; les variables CSS natives suffisent.
- Thème en `localStorage` ou par script en ligne dans `<head>` : flash ou CSP affaiblie.
- Route serveur ou `fetch()` pour enregistrer le thème : contraire à CLAUDE.md §4.3 et disproportionné.
- Liste blanche du thème écrite dans Twig : non testable unitairement, dispersée.
- Flashes laissés page par page : dix boucles à restyler et des classes incohérentes ; la centralisation garde les deux classes `alert-danger` / `alert-error` pour ne casser aucun test.
- Pages d'erreur héritant de `base.html.twig` : le composant `Menu` interroge la base, ce qui ferait échouer la page 500 quand la base est en cause.
- Onglets JavaScript pour le compte et pour connexion / inscription (comme dans Stitch) : les pages et routes existent déjà ; des liens sont plus simples, accessibles et testables.
- Police d'icônes auto-hébergée : plus lourde et moins accessible que quelques SVG.

## Questions ouvertes pour l'humain (tranchées le 2026-12-13)

**Réponse de l'humain le 2026-12-13 : valeurs par défaut acceptées** pour les questions 1 à 5 (nom « Instruments de musique », logotype texte et favicon actuel, pas de `/familles`, en-tête complet partout sauf erreurs, pas de recherche / tri / filtres). Les questions 6 à 8 restent à traiter hors de l'étape (juriste, contenus) ; d'ici là, aucun texte de réassurance ni de mentions légales n'est inventé.

1. **Nom affiché du site** : les maquettes portent le logo « Résonance » (nom de la charte) ; le site s'appelle aujourd'hui « Instruments de musique ». Proposition par défaut du plan : garder « Instruments de musique » dans l'en-tête et le `<title>`, « Résonance » restant le nom de la charte.
2. **Logo et favicon** : aucun dessin dans le dépôt. Par défaut : logotype en texte (Playfair Display) et favicon émoji actuel, jusqu'à fourniture d'un SVG.
3. **Page d'index des familles** (`/familles`) : l'écran « atlas » de Stitch peut correspondre à l'accueil actuel ou à une nouvelle page. Par défaut : l'accueil tient lieu d'atlas, aucune route ajoutée.
4. **En-tête réduit** (connexion, fiche produit, charte §6.6) : par défaut, en-tête complet partout sauf les pages d'erreur.
5. **Recherche, tri et filtres du catalogue** montrés dans les maquettes : absents du code, hors périmètre de l'étape 12 sauf décision contraire.
6. **Exemption de consentement du cookie de thème** (un an) : à faire confirmer (ADR 0006) ; sans effet sur l'architecture.
7. **Mentions légales et page de confidentialité** : contenus non décidés ; seul l'emplacement des liens est prévu au pied de page.
8. **Bloc de réassurance** de la fiche produit : textes à fournir ou à valider (aucune promesse de délai, de garantie ou de retour non décidée).
