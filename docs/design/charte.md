# Charte graphique « Résonance »

Guide de la charte du site public (étape 12 de `PLAN.md`).

- **Source :** projet Google Stitch « instruments-de-musique.net » (id `17688454438812429589`, serveur MCP `stitch`), chartes « Résonance — Design System » (thème clair) et « Résonance — Design System (Mode Sombre) ».
- **Relevé :** 2026-12-12 ; revu le 2026-12-13 (jetons inchangés ; 28 écrans, composants des nouveaux écrans ajoutés au §6.6). Copie brute des deux chartes et inventaire des écrans : `docs/design/stitch-resonance.md`. Si la charte change dans Stitch, mettre les deux documents à jour.
- **Statut :** référence visuelle. Le HTML de Stitch (classes Tailwind, Google Fonts et Material Symbols chargés par CDN, textes d'exemple) **n'est jamais copié tel quel** : on reprend les valeurs (jetons) et on les traduit en variables CSS servies par AssetMapper.
- **Décidé le 2026-12-13 (humain) :** **CSS simple** (variables CSS servies par AssetMapper, ni Tailwind ni préprocesseur) ; écarts Stitch tranchés au §9. Les noms de variables CSS de ce document restent une proposition, à confirmer au lot qui écrit `assets/styles/`.

---

## 1. Identité

Résonance est à la fois une encyclopédie des instruments du monde et une boutique spécialisée. La charte décrit un **minimalisme de galerie** :

- de larges espaces vides et des filets fins peu contrastés plutôt que des ombres ;
- des coins nets (`2px` à `4px`), qui donnent un air de musée ;
- un contraste marqué entre un serif éditorial (**Playfair Display**) et une sans-serif lisible (**Raleway**) ;
- la photographie d'objet et le récit au premier plan.

Il y a deux thèmes : le thème **clair** (« galerie », par défaut quand ni le cookie ni `prefers-color-scheme` n'indiquent autre chose) et le thème **sombre** (« salle de concert feutrée », noirs minéraux, jamais `#000000` pur).

---

## 2. Couleurs

### 2.1 Rôles

| Rôle | Usage |
|---|---|
| `primary` | Actions principales, liens de navigation actifs, boutons d'exploration, titres d'ancrage. |
| `secondary` | Badges éditoriaux, étiquettes (famille, origine), indicateurs audio, points d'attention marchands. |
| `tertiary` | Accent secondaire chaud (bois, cuivres) ; usage rare. |
| `error` | Messages d'erreur, validation de formulaires. |
| `surface*` | Fonds, par niveaux de ton (pas d'ombre) : `surface` → `surface-container-low` → `surface-container`… |
| `outline` / `outline-variant` | Bordures et filets ; `outline-variant` pour les filets de cartes. |
| `on-*` | Couleur du texte posé sur le rôle correspondant (`on-primary` sur `primary`, etc.). |

### 2.2 Palettes

| Jeton | Clair | Sombre |
|---|---|---|
| `primary` | `#003B43` | `#9ACFDA` |
| `on-primary` | `#FFFFFF` | `#00363D` |
| `primary-container` | `#1A535C` | `#1A535C` |
| `on-primary-container` | `#90C5CF` | `#90C5CF` |
| `secondary` | `#9E4129` | `#FFB4A1` |
| `on-secondary` | `#FFFFFF` | `#601401` |
| `secondary-container` | `#FF8B6D` | `#822D16` |
| `on-secondary-container` | `#75230D` | `#FFA087` |
| `tertiary` | `#4F2D0A` | `#F3BB8D` |
| `on-tertiary` | `#FFFFFF` | `#4A2806` |
| `tertiary-container` | `#6A431F` | `#6A431F` |
| `on-tertiary-container` | `#E8B184` | `#E8B184` |
| `error` | `#BA1A1A` | `#FFB4AB` |
| `on-error` | `#FFFFFF` | `#690005` |
| `error-container` | `#FFDAD6` | `#93000A` |
| `on-error-container` | `#93000A` | `#FFDAD6` |
| `background` | `#F8F9FA` | `#111414` |
| `on-background` | `#191C1D` | `#E1E3E3` |
| `surface` | `#F8F9FA` | `#111414` |
| `surface-dim` | `#D9DADA` | `#111414` |
| `surface-bright` | `#F8F9FA` | `#373A3A` |
| `surface-container-lowest` | `#FFFFFF` | `#0C0F0F` |
| `surface-container-low` | `#F3F4F4` | `#191C1D` |
| `surface-container` | `#EDEEEE` | `#1D2021` |
| `surface-container-high` | `#E7E8E9` | `#282A2B` |
| `surface-container-highest` | `#E1E3E3` | `#333536` |
| `on-surface` | `#191C1D` | `#E1E3E3` |
| `surface-variant` | `#DCE4E6` | `#40484A` |
| `on-surface-variant` | `#40484A` | `#C0C8CA` |
| `outline` | `#70797A` | `#8A9294` |
| `outline-variant` | `#C0C8CA` | `#40484A` |
| `inverse-surface` | `#2E3131` | `#E1E3E3` |
| `inverse-on-surface` | `#F0F1F1` | `#2E3131` |
| `inverse-primary` | `#9ACFDA` | `#30666F` |
| `accent` | `#D46A4E` | `#FFB4A1` |

### 2.3 Variables CSS (proposition)

Un jeu de variables par thème, nommées selon le rôle et jamais selon la teinte. Les composants n'utilisent que ces variables, jamais une valeur hexadécimale.

```css
:root,
:root[data-theme="light"] {
  color-scheme: light;
  --color-primary: #003B43;
  --color-on-primary: #FFFFFF;
  /* … un --color-<jeton> par ligne du tableau 2.2 */
}

:root[data-theme="dark"] {
  color-scheme: dark;
  --color-primary: #9ACFDA;
  --color-on-primary: #00363D;
  /* … */
}

/* Sans cookie : le thème suit le système. */
@media (prefers-color-scheme: dark) {
  :root:not([data-theme]) { /* mêmes valeurs que [data-theme="dark"] */ }
}
```

L'attribut `data-theme` est écrit sur `<html>` par Twig à partir du cookie (valeur en liste blanche `light` / `dark`, sinon pas d'attribut). Voir la ligne « Deux thèmes » de l'étape 12 dans `PLAN.md`.

---

## 3. Typographie

### 3.1 Familles

| Famille | Usage | Variable proposée |
|---|---|---|
| **Playfair Display** (serif) | Grands titres éditoriaux, noms d'instruments | `--font-headline` |
| **Raleway** (sans-serif) | Interface, navigation, textes courants, boutons | `--font-body` |
| **Red Hat Mono** (chasse fixe) | Prix, références organologiques, coordonnées, durées audio, métadonnées | `--font-mono` |

Les polices sont **auto-hébergées** dans `assets/` (WOFF2, `font-display: swap`). Aucun chargement depuis Google Fonts (RGPD), contrairement aux maquettes Stitch. Prévoir une pile de secours (`Georgia, serif` ; `system-ui, sans-serif` ; `ui-monospace, monospace`). Les chiffres en `Red Hat Mono` s'affichent en `font-variant-numeric: tabular-nums`.

### 3.2 Échelle

| Niveau | Famille | Taille / interligne | Graisse | Approche |
|---|---|---|---|---|
| `display-lg` | Playfair Display | 56 / 62 px | 600 | −0,5 px |
| `display-lg-mobile` | Playfair Display | 32 / 38 px | 600 | −0,25 px |
| `display-md` | Playfair Display | 40 / 46 px | 500 | −0,25 px |
| `display-md-mobile` | Playfair Display | 28 / 34 px | 500 | −0,2 px |
| `headline-lg` | Playfair Display | 32 / 38 px | 500 | −0,2 px |
| `headline-md` | Playfair Display | 24 / 30 px | 500 | 0 |
| `headline-sm` | Raleway | 18 / 24 px | 600 | 0 |
| `body-lg` | Raleway | 17 / 26 px | 400 | 0 |
| `body-md` | Raleway | 15 / 22 px | 400 | 0,1 px |
| `body-sm` | Raleway | 13 / 18 px | 400 | 0,15 px |
| `label-lg` | Raleway | 14 / 20 px | 600 | 0,25 px |
| `label-md` | Raleway | 12 / 16 px | 600 | 0,4 px |
| `label-sm` | Red Hat Mono | 12 / 16 px (les deux thèmes, §9) | 500 | 0,5 px |
| `mono-md` | Red Hat Mono | 14 / 20 px | 500 | 0 |

Tout niveau au-dessus de `32px` a une variante `-mobile` : on passe de la version mobile à la version bureau au point de rupture `md` (voir §4). Dans le CSS, exprimer les tailles en `rem` (base 16 px) pour respecter le zoom du navigateur.

---

## 4. Mise en page et espacements

- **Bureau (référence 1280 px) :** grille centrée, `max-width: 1280px`, 12 colonnes, gouttières de `24px`, marges latérales de `40px`.
- **Mobile (référence 390 px) :** grille fluide de 4 colonnes, marges et gouttières de `16px`.
- **Rythme vertical :** pas de `8px`.
- **Point de rupture :** Stitch utilise le `md` de Tailwind (768 px) ; à reprendre tel quel, sauf décision contraire. On écrit d'abord pour mobile.

| Jeton | Valeur | Variable proposée |
|---|---|---|
| `gutter-xs` | 4px | `--space-xs` |
| `gutter-sm` | 8px | `--space-sm` |
| `gutter-md` | 16px | `--space-md` |
| `gutter-lg` | 24px | `--space-lg` |
| `gutter-xl` | 32px | `--space-xl` |
| `section` | 64px | `--space-section` |
| `page-margin` | 24px | `--space-page` |

Marges de page retenues (§9) : `16px` en mobile, `24px` à partir de 768 px, `40px` à partir de 1280 px (le jeton `page-margin` de Stitch, `24px`, ne vaut que pour la tablette).

---

## 5. Formes, élévation, mouvement

### 5.1 Rayons

| Jeton | Valeur | Usage |
|---|---|---|
| `sm` | 2px | Photographies |
| `DEFAULT` | 4px | Cartes, boutons, champs |
| `md` | 6px | — |
| `lg` | 8px | — |
| `xl` | 12px | — |
| `full` | 9999px | Puces (filtres, étiquettes), boutons icône, lecteur audio compact |

### 5.2 Élévation

**Aucune ombre portée.** La profondeur vient des différences de ton et des filets :

- carte = fond `surface-container-lowest` posé sur `surface`, bordure `1px` en `outline-variant` ;
- survol = la bordure passe en `primary` (ou `outline`), sans déplacement ;
- en sombre, ni lueur ni effet néon.

### 5.3 Mouvement

| Jeton | Durée | Courbe | Usage |
|---|---|---|---|
| `state-change` | 120ms | `ease-out` | Boutons, liens, filtres |
| `surface-enter` | 240ms | `cubic-bezier(0.2, 0, 0, 1)` | Ouverture de tiroirs, panneaux |
| `surface-exit` | 160ms | `cubic-bezier(0.3, 0, 1, 1)` | Fermeture |

On n'anime que `opacity`, `transform` et les couleurs. Sous `prefers-reduced-motion: reduce`, les durées passent à `0` ou presque.

---

## 6. Composants

Ce sont les composants de la planche Stitch. Les classes sont à réécrire en CSS du projet (nommage à décider au lot CSS). La structure est identique dans les deux thèmes, seules les variables changent.

### 6.1 Boutons

| Variante | Fond / texte | Bordure | Survol | Remarques |
|---|---|---|---|---|
| Principal | `primary` / `on-primary` | — | opacité 0,9 (les deux thèmes) | `label-lg`, padding 12 × 24 px, rayon 4px ; aussi pour « Ajouter au panier » |
| Secondaire | `surface-container-lowest` / `primary` | `outline` | fond `surface-container-low` | Action secondaire (« Lire la fiche ») |
| Désactivé | `surface-container-high` / `on-surface-variant` | — | — | Opacité 0,6, `cursor: not-allowed` ; utiliser l'attribut `disabled` |
| Icône | `surface-container-lowest` / `primary` | `outline-variant` | bordure `primary`, fond `surface-container-low` | 40 × 40 px, rond ; **`aria-label` obligatoire** |
| Avec icône (accent) | `secondary` / `on-secondary` | — | opacité 0,9 | padding 10 × 20 px, espacement 8px ; repères éditoriaux seulement (pas « Ajouter au panier », §9) |

Le focus est toujours visible : contour de `2px` en `primary` (`secondary` pour la variante accent), décalé de `2px`, sur `:focus-visible`.

### 6.2 Cartes

| Variante | Rendu | Usage |
|---|---|---|
| `card-elevated` | Fond `surface-container-lowest`, filet `outline-variant`, rayon 4px, `overflow: hidden` | Carte avec image pleine largeur (instrument, produit) |
| `card-action` | Idem, padding 24px, espacement 16px, contenu réparti verticalement | Encart avec bouton en pied |
| `card-interactive` | Idem, padding 24px ; toute la carte est un lien `<a>` ; survol : bordure `primary` | Famille, instrument dans une liste |
| `card-interactive-2` | Fond `surface-container-low`, sinon comme ci-dessus | Variante sur fond plus soutenu |

Pour une carte cliquable, utiliser un vrai `<a>` (pas un `div` avec `cursor: pointer`, comme dans la variante Stitch `card-interactive-2`).

### 6.3 Puces (chips)

| Variante | Rendu | Usage |
|---|---|---|
| Action | Pilule, filet `outline-variant`, fond `surface-container-lowest`, texte `on-surface`, `label-md` ; survol : bordure et texte `primary` | Filtre non sélectionné |
| Filtre sélectionné | Fond et bordure `primary`, texte `on-primary` | Filtre actif (`aria-pressed="true"`) |
| Saisie | Fond `surface-variant`, texte `on-surface`, avec bouton de retrait | Filtre appliqué, retirable |
| Avec icône | Comme Action ; survol en `secondary` | Repère géographique, extrait audio |

### 6.4 Typographie (planche)

- **Titre d'affichage :** `display-lg-mobile` → `display-lg` à partir de `md`, `on-surface`, `text-wrap: balance`.
- **Paragraphe :** `body-md`, `on-surface-variant`, largeur limitée (~65 caractères), `text-wrap: pretty`.
- **Étiquette :** `label-md` en `secondary` ; pour les étiquettes courtes de métadonnées (famille, origine), chasse fixe et capitales par `text-transform: uppercase` (§9).

### 6.5 Icônes

Les maquettes utilisent Material Symbols chargé par CDN : **interdit** sur le site. Utiliser des SVG en ligne ou auto-hébergés, en `currentColor`, cachés aux lecteurs d'écran (`aria-hidden="true"`) quand un libellé textuel les accompagne.

### 6.6 Motifs relevés dans les écrans

Ces motifs ne figurent pas dans la planche de composants. Ils ont été relevés le 2026-12-13 dans les écrans catalogue, fiche produit, compte client, connexion et erreurs, et sont repris de la même façon dans les versions sombres et mobiles.

| Motif | Rendu dans Stitch | Règle pour le projet |
|---|---|---|
| **En-tête** | Collant (`sticky`), hauteur 80 px, fond `surface`, filet bas `outline-variant`. Logo « Résonance » en `headline-md` `primary` suivi d'une signature en `label-md` mono ; navigation en `label-lg` (lien actif en `primary` souligné de 2 px) ; bouton de thème (icône ronde) ; bouton panier avec compteur en `tabular-nums` | Navigation produite par le composant `Menu` (jamais codée en dur) ; lien actif signalé par `aria-current="page"` ; bouton de thème = contrôleur Stimulus + cookie (Stitch bascule une classe `dark` en JS, à ne pas reprendre) |
| **En-tête réduit** | Pages de connexion et fiche produit : logo + lien de retour seulement | À décider page par page ; la connexion peut garder un en-tête réduit |
| **Pied de page** | Fond `surface-container-lowest`, filet haut, logo + phrase en `body-sm` | Mentions légales et liens RGPD à ajouter |
| **Champ de formulaire** | Libellé `label-md` au-dessus, champ sur fond `surface`, rayon 4px, bordure `outline-variant`, focus `primary` | Bordure en **`outline`** (§8 : `outline-variant` ne suffit pas pour un champ) ; erreurs en `error` sous le champ, reliées par `aria-describedby` ; formulaires Symfony rendus par un thème de formulaire Twig unique |
| **Recherche / tri** | Champ avec icône de loupe intégrée, `select` de tri à côté | `<label>` réel (pas seulement un `placeholder`) |
| **Sélecteur à onglets** | Deux boutons côte à côte dans un cadre `surface-container-low` (connexion / création de compte, 404 / 500) | Connexion et inscription restent **deux pages** (routes distinctes) ; le sélecteur devient deux liens, l'actif en `aria-current` |
| **Navigation latérale** | Compte client : colonne de boutons, l'actif en fond `primary` | Des liens vers des pages (commandes, adresses, profil), pas des onglets JS |
| **Options en cartes** | Boutons radio dans des cartes bordées ; carte choisie en bordure `primary` | Vrais `input type="radio"` ; état choisi via `:has(:checked)` |
| **Fiche technique** | Liste `dl` dans une carte, lignes séparées par des filets ; `dt` en `body-sm`, `dd` en `label-md` mono | Pour les caractéristiques d'un produit ou d'un instrument |
| **Bloc de réassurance** | Liste à icônes sur fond `surface-container-low` | Textes conformes à la réalité (pas de promesse de délai non tenue) |
| **Pastille de statut** | Pilule `surface-variant`, texte `primary`, `label-md` mono (« Livrée ») | Un libellé par état de `OrderStatus` ; l'état ne se lit pas qu'à la couleur. Couleurs retenues : en attente `on-secondary` / `secondary`, payée et expédiée `on-primary` / `primary`, annulée `on-error-container` / `error-container` (§8) |
| **Carte produit** | `card-action` : image 4:3, origine en `label-md` mono `secondary`, disponibilité en `primary`, titre `headline-md`, résumé `body-sm`, pied avec prix `mono-md` et bouton « Ajouter » | Sur les cartes, simple lien « Voir la fiche » (bouton secondaire) ; l'ajout au panier (`AddToCartButtonComponent`, Live) se fait sur la fiche produit. Le bouton d'écoute est supprimé (pas d'audio dans le modèle) |
| **Page d'erreur** | Carte centrée : code en `display-lg` mono (`secondary` pour 404, `error` pour 500), titre `display-md`, texte `body-lg`, deux boutons | Gabarits `templates/bundles/TwigBundle/Exception/error404.html.twig` et `error.html.twig` ; la 500 ne s'appuie sur aucune requête Doctrine |

Contenus des maquettes **sans équivalent dans le projet**, à ne pas reprendre sans décision : extraits audio, choix d'accordage et d'étui sur la fiche produit, « fiches sauvegardées », diapason de référence, certificats PDF, bouton « Continuer en tant que… », lien « Mot de passe oublié » (fonction encore absente, voir les points ouverts de `.claude/MEMORY.md`).

---

## 7. Ton et contenus

- **Ton :** érudit, chaleureux et concret, jamais pompeux ni publicitaire (bois d'épicéa, boyaux filés, résonance sympathique, gestes de luthier).
- **Casse :** casse de phrase pour les titres, boutons et liens de navigation (« Explorer l'atlas », pas « Explorer L'Atlas »).
- **Libellés d'action :** des verbes précis (« Explorer l'atlas », « Écouter un extrait », « Ajouter au panier », « Lire la fiche »).
- **Prix et mesures :** format français avec espace insécable avant le symbole (`1 280 €`), affiché par le filtre Twig `money` ; métadonnées techniques en `Red Hat Mono` avec `tabular-nums` ; unités métriques.
- **Images :** photographies de studio sur fond neutre, assorties aux deux thèmes ; texte alternatif obligatoire.

---

## 8. Accessibilité : contrastes mesurés

Ratios WCAG 2.x calculés sur les valeurs de la charte (texte courant : AA ≥ 4,5 ; grand texte et éléments d'interface : ≥ 3).

| Thème | Paire (texte / fond) | Ratio | Verdict |
|---|---|---|---|
| Clair | `on-surface` / `surface` | 16,26 | AA |
| Clair | `on-surface-variant` / `surface` | 8,88 | AA |
| Clair | `primary` / `surface` | 11,67 | AA |
| Clair | `on-primary` / `primary` | 12,30 | AA |
| Clair | `on-primary` / `primary-container` (survol) | 8,62 | AA |
| Clair | `secondary` / `surface` | 6,15 | AA |
| Clair | `on-secondary` / `secondary` | 6,48 | AA |
| Clair | `accent` `#D46A4E` / `surface` | 3,34 | **Grand texte ou décor seulement** |
| Clair | `outline` / `surface` | 4,23 | Bordure de champ : OK (≥ 3) |
| Clair | `outline-variant` / `surface` | 1,61 | Filet décoratif seulement |
| Sombre | `on-surface` / `surface` | 14,37 | AA |
| Sombre | `on-surface-variant` / `surface` | 10,90 | AA |
| Sombre | `primary` / `surface` | 10,86 | AA |
| Sombre | `on-primary` / `primary` | 7,72 | AA |
| Sombre | `secondary` / `surface` | 10,84 | AA |
| Sombre | `on-secondary` / `secondary` | 7,69 | AA |
| Sombre | `on-primary-container` / `primary-container` | 4,55 | AA (de justesse) |
| Sombre | `on-primary` / `primary-container` | 1,53 | **Interdit** (d'où le survol par opacité en sombre) |
| Sombre | `outline` / `surface` | 5,84 | Bordure de champ : OK |
| Sombre | `outline-variant` / `surface` | 1,98 | Filet décoratif seulement |
| Clair | `on-primary-container` / `primary-container` (alerte de succès) | 4,55 | AA (de justesse) |
| Clair | `on-secondary-container` / `secondary-container` (alerte, bandeau de paiement factice) | 4,58 | AA (de justesse) |
| Sombre | `on-secondary-container` / `secondary-container` (idem) | 4,55 | AA (de justesse) |
| Clair | `on-primary` / `primary` (pastilles « payée » et « expédiée ») | 12,30 | AA |
| Sombre | `on-primary` / `primary` (idem) | 7,72 | AA |
| Clair | `on-secondary` / `secondary` (pastille « en attente ») | 6,48 | AA |
| Sombre | `on-secondary` / `secondary` (idem) | 7,69 | AA |
| Clair | `on-error-container` / `error-container` (alerte d'erreur, pastille « annulée ») | 7,24 | AA |
| Sombre | `on-error-container` / `error-container` (idem) | 7,24 | AA |
| Clair | `on-error` / `error` (`.btn-danger`, entrée « Supprimer mon compte » active) | 6,46 | AA |
| Sombre | `on-error` / `error` (idem) | 7,72 | AA |
| Clair | `error` / `surface-container-lowest` (code de l'erreur 500, lien « Supprimer mon compte ») | 6,46 | AA |
| Sombre | `error` / `surface-container-lowest` (idem) | 11,34 | AA |
| Clair | `secondary` / `surface-container-lowest` (origine d'une carte produit, code 404) | 6,48 | AA |
| Sombre | `secondary` / `surface-container-lowest` (idem) | 11,27 | AA |
| Clair | `primary` / `surface-container-lowest` (cartes, bouton secondaire) | 12,30 | AA |
| Sombre | `primary` / `surface-container-lowest` (idem) | 11,29 | AA |
| Clair / Sombre | `outline` / `surface-container-lowest` (bordure de champ sur carte) | 4,46 / 6,07 | Composant d'interface : OK (≥ 3) |

Règles qui en découlent :

- `accent` (`#D46A4E`) ne porte jamais de texte courant en thème clair ; pour du texte, prendre `secondary`.
- Les filets `outline-variant` ne suffisent pas à délimiter un élément interactif : un champ de formulaire a une bordure `outline`.
- Le survol du bouton principal se fait par opacité 0,9 dans les deux thèmes (§9) ; ne jamais poser `on-primary` sur `primary-container` en thème sombre.
- Toute nouvelle paire de couleurs se vérifie dans **les deux thèmes**.

---

## 9. Écarts relevés dans Stitch (tranchés le 2026-12-13)

Propositions acceptées par l'humain le 2026-12-13 ; décision consignée dans l'ADR 0006.

1. **`label-sm` :** 11 px dans la charte claire, 12 px dans la charte sombre. **Retenu : 12 px dans les deux thèmes** (lisibilité de la chasse fixe en petit corps).
2. **Marges de page :** le jeton `page-margin` vaut `24px`, le texte de la charte dit `40px` (bureau) et `16px` (mobile). **Retenu : 16 px en mobile, 24 px à partir de 768 px, 40 px à partir de 1280 px.**
3. **Étiquettes :** la planche les met en capitales et en chasse fixe, alors que la charte demande la casse de phrase. **Retenu : capitales autorisées pour les seules étiquettes courtes de métadonnées (famille, origine), par `text-transform: uppercase`**, jamais tapées en capitales dans le texte ; casse de phrase partout ailleurs.
4. **Survol des boutons :** clair (changement de fond) et sombre (opacité 0,9) différaient. **Retenu : opacité 0,9 dans les deux thèmes** (voir 8), ce qui évite aussi la paire interdite `on-primary` / `primary-container` en sombre (§8).
5. **`accent` :** jeton à part (`#D46A4E` en clair). **Retenu : décor seulement (filets, pictogrammes) en thème clair**, jamais de texte courant ; pour du texte, `secondary`.
6. **Écrans manquants dans Stitch :** soldé le 2026-12-13 ; catalogue, fiche produit, compte client, connexion / inscription et pages d'erreur existent en bureau, mobile et bureau sombre ; l'atlas, la fiche instrument et le panier ont leur version sombre. Pas de mobile sombre : il se déduit du mobile clair et des variables du thème sombre.
7. **Bouton d'achat principal :** la planche donnait « Ajouter au panier » en variante accent (`secondary`), les écrans en `primary`. **Retenu : `primary`** pour « Ajouter au panier » (action principale de la page) ; `secondary` réservé aux repères éditoriaux et aux badges.
8. **Survol du bouton principal :** **Retenu : opacité 0,9 partout.**
9. **Bordure des champs :** les écrans utilisaient `outline-variant` (contraste 1,61 en clair). **Retenu : `outline`** (règle du §8).
10. **Technique :** **CSS simple** (variables CSS + feuilles servies par AssetMapper), ni Tailwind ni `symfonycasts/tailwind-bundle`.
