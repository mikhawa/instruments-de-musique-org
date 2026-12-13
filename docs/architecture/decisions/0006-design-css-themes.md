# 0006 — Design du site public : CSS simple, thèmes clair / sombre par cookie, polices auto-hébergées

- **Date :** 2026-12-13
- **Statut :** accepté. Les décisions de l'humain du 2026-12-12 (thèmes, cookie) et du 2026-12-13 (CSS simple, polices, écarts Stitch) sont consignées ici. Deux questions restent ouvertes (fin du document) ; elles ne bloquent pas l'étape.
- **Plan d'implémentation :** [`docs/architecture/plans/etape-12-design.md`](../plans/etape-12-design.md) (15 lots)
- **Complète :**
  - CLAUDE.md §2.2 : Twig + AssetMapper, zéro Node.js ;
  - CLAUDE.md §4.1 : menus produits par le composant `Menu`, jamais codés en dur ; contenus riches nettoyés (`sanitize_html`) ;
  - CLAUDE.md §4.3 : panier par composants Live, aucun `fetch()` manuel ;
  - ADR 0002 / 0003 : RGPD (aucune donnée personnelle transmise à un tiers) ;
  - ADR 0004 / 0005 : emails (confirmation, expédition) et back-office EasyAdmin, dont l'apparence est seulement harmonisée.
- **Sources du design :** `docs/design/charte.md` (règles retenues, contrastes mesurés §8, écarts tranchés §9) et `docs/design/stitch-resonance.md` (relevé brut versionné de la charte Stitch « Résonance »).

## Contexte

Étape 12 de `PLAN.md`. Le front public fonctionne mais reste minimal : `assets/styles/app.css` (une soixantaine de lignes, police système, quatre variables `--couleur-*`), aucun thème, aucune police chargée. Les pages existent déjà (familles, instruments, catalogue, panier Live, commande, paiement factice, compte, connexion, erreurs).

Le design est dessiné dans Google Stitch (projet « instruments-de-musique.net ») : deux chartes, claire et sombre, et des écrans en bureau, mobile et bureau sombre. Le code produit par Stitch ne convient pas au projet :

- il repose sur **Tailwind par CDN**, **Google Fonts** et **Material Symbols** chargés depuis les serveurs de Google : chaque visite transmettrait l'adresse IP du visiteur à un tiers (RGPD), et les ressources externes compliqueraient une future CSP ;
- il bascule le thème par une classe `dark` posée en JavaScript après le chargement, ce qui provoque un **flash** du mauvais thème ;
- il contient des textes d'exemple et des fonctions absentes du modèle (audio, accordage, « fiches sauvegardées »…).

Contraintes du projet : AssetMapper sans Node.js (CLAUDE.md §2.2), Stimulus et Turbo déjà installés (`importmap.php`), pas de `fetch()` manuel (§4.3), contrastes WCAG AA, tests fonctionnels existants à garder verts.

Plusieurs valeurs de Stitch se contredisaient (taille de `label-sm`, marges de page, capitales, survols, rôle d'`accent`, bouton d'achat, bordure des champs) ; certaines paires de couleurs échouent au contraste (charte §8).

## Décision

1. **Stitch est une référence visuelle, jamais du code.**
   - Les gabarits Twig sont réécrits à partir des maquettes, avec les vraies données, le composant `Menu` et les composants Live existants.
   - Aucun HTML, aucune classe utilitaire Tailwind ni aucun texte d'exemple de Stitch n'est copié.
   - Les contenus des maquettes sans équivalent dans le modèle (charte §6.6, dernier paragraphe) ne sont pas repris sans décision.
   - La règle qui fait foi est `docs/design/charte.md` ; `docs/design/stitch-resonance.md` n'est qu'un relevé.

2. **CSS simple, servi par AssetMapper** (décision de l'humain du 2026-12-13).
   - Feuilles dans `assets/styles/` : un fichier de jetons (variables CSS) et des feuilles par couche (base, mise en page, composants, pages). Leur découpage exact relève du plan.
   - Ni Tailwind, ni `symfonycasts/tailwind-bundle`, ni préprocesseur (Sass, PostCSS), ni Node.js, ni framework CSS.
   - Variables nommées selon le **rôle** et jamais selon la teinte (`--color-primary`, `--color-on-surface`, `--font-*`, `--space-*`, rayons, ombres) : charte §2.3. Les composants n'emploient que ces variables, jamais une valeur hexadécimale en dur.
   - Les anciennes variables `--couleur-*` de `app.css` disparaissent au profit des jetons de la charte.
   - Fonctions CSS natives autorisées (`:has()`, `clamp()`, imbrication native, `@layer`) dans la limite des navigateurs « evergreen » ; pas de prise en charge d'Internet Explorer.

3. **Deux thèmes, clair et sombre** (décision de l'humain du 2026-12-12).
   - Palettes `light` et `dark` de la charte « Résonance » (charte §2.2).
   - Un jeu de variables par thème : `:root, :root[data-theme="light"]`, `:root[data-theme="dark"]`, et `@media (prefers-color-scheme: dark) { :root:not([data-theme]) { … } }` pour le cas sans choix explicite (charte §2.3). `color-scheme` est déclaré dans chaque thème (contrôles natifs, barres de défilement).
   - Les valeurs du thème sombre ne sont écrites qu'une fois si possible ; à défaut, la duplication entre `[data-theme="dark"]` et la requête média est acceptée, et un test vérifie que les deux blocs déclarent les mêmes variables (voir Conséquences).

4. **Thème mémorisé dans un cookie, lu au rendu serveur** (décision de l'humain du 2026-12-12).
   - **Lecture :** Twig écrit `data-theme="light"` ou `data-theme="dark"` sur `<html>` dès le rendu serveur. Pas de flash, et aucun script en ligne dans `<head>` (compatible avec une future CSP stricte).
   - **Liste blanche en PHP, pas dans le gabarit :** une petite extension Twig (par exemple une fonction `theme()` adossée à une enum `light` / `dark`) lit le cookie de la requête courante et renvoie la valeur reconnue ou `null`. Toute autre valeur est ignorée ; dans ce cas, l'attribut est absent et `prefers-color-scheme` s'applique. La valeur du cookie n'est jamais recopiée telle quelle dans le HTML.
   - **Écriture :** un contrôleur Stimulus (bouton de bascule) pose le cookie par `document.cookie` et met à jour `data-theme` sur `document.documentElement`. Aucun `fetch()`, aucune route serveur.
   - **Attributs du cookie :** `Path=/`, `SameSite=Lax`, `Secure` quand la page est servie en HTTPS, durée d'**un an** (`Max-Age=31536000`). Le cookie n'est pas `HttpOnly` : il est écrit par JavaScript, et il ne contient aucune donnée sensible.
   - **Contenu :** uniquement `light` ou `dark`. Aucune donnée personnelle, aucun identifiant.
   - **Bouton accessible :** élément `<button>` avec un libellé explicite, `aria-pressed` (ou un libellé qui change avec l'état), utilisable au clavier, focus visible.
   - **Turbo Drive :** il remplace le `<body>` mais pas les attributs de `<html>` ; c'est le contrôleur Stimulus qui maintient `data-theme` après une bascule, et chaque rendu serveur suivant relit le cookie.
   - **Sans JavaScript :** le thème suit `prefers-color-scheme` ; le bouton n'est pas utilisable (il peut être masqué tant que le contrôleur n'est pas connecté).
   - **Exemption de consentement :** un cookie de personnalisation d'interface choisi par l'utilisateur, sans donnée personnelle, relève en principe de l'exemption de l'article 5(3) de la directive ePrivacy (avis 04/2012 du G29, cookies de « personnalisation de l'interface utilisateur »). L'avis recommande toutefois une durée courte ou une information visible pour un cookie persistant. **À confirmer** (voir Questions ouvertes) ; en attendant, le cookie est mentionné dans la future page de confidentialité.

5. **Polices auto-hébergées** (décision de l'humain du 2026-12-13).
   - Playfair Display (titres), Raleway (texte), Red Hat Mono (étiquettes, chiffres), en **WOFF2**, versionnées dans `assets/` et servies par AssetMapper (les `url()` des feuilles CSS sont versionnées par AssetMapper).
   - `@font-face` déclarés dans le dépôt, `font-display: swap`, sous-ensembles latin / latin étendu (accents français) ; fichiers variables si la taille le justifie (choix du plan).
   - Licence SIL Open Font License : le texte de la licence est versionné à côté des fichiers.
   - **Aucune ressource externe** : ni `fonts.googleapis.com`, ni `fonts.gstatic.com`, ni Material Symbols, ni aucun CDN.

6. **Icônes en SVG**, versionnées dans le dépôt et rendues dans le HTML (pas de police d'icônes, aucun appel réseau au rendu). Une icône décorative porte `aria-hidden="true"` ; une icône seule dans un bouton est accompagnée d'un libellé accessible. L'outil de rendu (inclusion Twig ou `symfony/ux-icons` avec icônes stockées localement) est choisi par le plan, à condition qu'aucune requête vers un service d'icônes n'ait lieu à l'exécution.

7. **Écarts Stitch tranchés** (décision de l'humain du 2026-12-13, charte §9) :
   - `label-sm` : **12 px** dans les deux thèmes ;
   - marges de page : **16 px** en mobile, **24 px** à partir de 768 px, **40 px** à partir de 1280 px (mobile d'abord) ;
   - capitales réservées aux **étiquettes courtes de métadonnées** (famille, origine), obtenues par `text-transform: uppercase`, jamais tapées en capitales ; casse de phrase partout ailleurs ;
   - survol du bouton principal : **opacité 0,9** dans les deux thèmes (évite la paire interdite `on-primary` / `primary-container` en sombre) ;
   - `accent` : **décor seulement** en thème clair (filets, pictogrammes), jamais de texte courant ; pour du texte, `secondary` ;
   - « Ajouter au panier » en variante **`primary`** ; `secondary` réservé aux repères éditoriaux et aux badges ;
   - bordure des champs de formulaire en **`outline`** (et non `outline-variant`, contraste insuffisant).

8. **Accessibilité.** Contrastes WCAG AA vérifiés **dans les deux thèmes** pour toute paire de couleurs (charte §8) ; focus visible ; navigation au clavier ; textes alternatifs ; `prefers-reduced-motion` respecté ; un état (statut de commande, lien actif) ne se lit jamais qu'à la couleur ; lien actif du menu signalé par `aria-current="page"`.

9. **Hors du site public.**
   - **Emails** (confirmation, expédition) : **thème clair seulement**, harmonisés avec la charte (couleurs, typographie de repli), sans requête média `prefers-color-scheme` ni police distante.
   - **EasyAdmin** : garde son propre mode sombre ; `assets/styles/admin.css` l'harmonise avec les couleurs du site sans le restyler entièrement, et ne lit pas le cookie de thème du site public.

10. **Aucun impact sur le métier.** Pas d'entité, pas de migration, pas de modification du workflow `order_process` ni de ses événements, pas de changement de `PaymentGatewayInterface`. Les montants restent en centimes et s'affichent par le filtre `money`. Les composants Live (`CartLiveComponent`, `AddToCartButtonComponent`) et le composant `Menu` sont restylés, pas réécrits dans leur logique.

## Conséquences

- Les pages publiques ne chargent plus aucune ressource tierce : rien n'est transmis à Google, et une CSP `default-src 'self'` devient possible (en-têtes à traiter avec les points ouverts de l'audit de l'étape 11).
- Le HTML rendu dépend d'un cookie. Aucun cache HTTP partagé n'existe aujourd'hui (les pages avec session sont privées) ; si un cache de pages publiques est ajouté plus tard, il devra varier sur ce cookie (`Vary: Cookie`) ou ne pas écrire l'attribut côté serveur.
- Le poids des polices s'ajoute au premier chargement (trois familles WOFF2) ; il est limité par les sous-ensembles et, si utile, le préchargement de la seule police de texte.
- Tests attendus (détail dans le plan) :
  - fonctionnels : cookie `light` → `<html data-theme="light">` ; cookie `dark` → `data-theme="dark"` ; cookie absent ou valeur hors liste (y compris une tentative d'injection) → pas d'attribut ;
  - unitaires : l'extension Twig de thème et sa liste blanche ;
  - d'architecture : aucune référence à `fonts.googleapis.com`, `fonts.gstatic.com`, Material Symbols, Tailwind ou à un CDN dans `templates/` et `assets/` ; aucun `|raw` nouveau sur du contenu non nettoyé ; mêmes variables déclarées par le thème sombre explicite et par sa variante `prefers-color-scheme` si elles sont dupliquées ;
  - non-régression : tests fonctionnels existants verts (sélecteurs adaptés si nécessaire), `lint:twig` OK.
- Le contrôle visuel de chaque page dans les deux thèmes, sur bureau et mobile, reste manuel (pas d'outil de capture d'écran dans la stack).
- Toute nouvelle couleur passe par un jeton et se vérifie dans les deux thèmes ; la charte (`docs/design/charte.md`) est mise à jour à chaque nouveau composant.

## Alternatives écartées

- **Tailwind par `symfonycasts/tailwind-bundle`** (binaire autonome, sans Node.js) : ajoute une étape de compilation et un binaire téléchargé, pousse à recopier le HTML de Stitch classe par classe, et alourdit les gabarits de classes utilitaires. Les jetons de la charte s'expriment aussi bien en variables CSS natives.
- **Tailwind ou polices par CDN, comme dans Stitch** : transmission de l'IP des visiteurs à des tiers (RGPD), dépendance réseau, incompatible avec une CSP stricte.
- **Préprocesseur (Sass via `symfonycasts/sass-bundle`)** : les variables CSS natives, l'imbrication native et `@layer` couvrent le besoin sans outil supplémentaire.
- **Thème en `localStorage` appliqué par JavaScript** : le serveur ne le connaît pas, d'où un flash du mauvais thème, ou un script bloquant en ligne dans `<head>` qui gêne la CSP.
- **Thème enregistré par une requête serveur (route + `fetch()` ou formulaire POST)** : contraire à CLAUDE.md §4.3 pour le `fetch()`, et une route pour un réglage d'affichage est disproportionnée (CSRF, limitation de débit).
- **Thème stocké en session ou sur le compte `User`** : inexistant pour un visiteur anonyme, et la session expire ; une colonne en base pour une préférence d'affichage n'apporte rien.
- **Cookie lu directement dans le gabarit** (`app.request.cookies.get(...)` comparé dans Twig) : la liste blanche serait dispersée et non testable unitairement ; elle est centralisée dans une extension PHP.
- **Thème sombre seulement par `prefers-color-scheme`, sans bouton** : ne répond pas à la décision de l'humain (choix explicite mémorisé).
- **Police d'icônes auto-hébergée (Material Symbols en WOFF2)** : fichier lourd pour quelques icônes, accessibilité moins nette (ligatures lues comme du texte) ; les SVG sont plus légers et stylables par `currentColor`.

## Questions ouvertes (non bloquantes)

- **Exemption de consentement du cookie de thème** (durée d'un an) : à faire confirmer (juriste ou DPO), comme les délais de conservation RGPD. Si l'exemption est refusée pour cette durée, la réduire suffit ; aucune architecture n'en dépend.
- **Page de confidentialité et mentions légales** (pied de page, charte §6.6) : leur contenu n'est pas décidé ; l'étape 12 prévoit l'emplacement des liens, pas le texte.
