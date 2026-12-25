# Étape 12, lot 12 : tests complémentaires et architecture du design

- **Date** : 2026-12-25 09:54
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| testeur | sonnet (Sonnet 5.6) | relecture des tests des lots 2 à 11, test d'architecture, compléments : OK |
| verificateur | haiku (claude-haiku-5-5) | règles des tests supprimés, linters, suites Unit / Validation / Integration : OK |
| session principale | opus (claude-opus-5-6) | briefs, fiche, mémoire |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `tests/Unit/Architecture/DesignArchitectureTest.php` — créé
- `tests/Unit/Architecture/SourcesDesign.php` — créé
- `tests/Integration/PastilleStatutTest.php` — créé
- `tests/Unit/Architecture/PagesErreurSansComposantTest.php` — supprimé
- `tests/Unit/Architecture/ThemeControleurSansReseauTest.php` — supprimé
- `tests/Functional/CommandesClientFonctionnelTest.php` — modifié
- `tests/Functional/CheckoutFonctionnelTest.php` — modifié
- `tests/Functional/PaiementFacticeFonctionnelTest.php` — modifié
- `tests/Functional/SuppressionCompteFonctionnelTest.php` — modifié
- `tests/Integration/OrderShippedMailerTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-25_09-54_Etape-12-lot-12-tests-architecture-design.md` — créé

## Résumé des changements

- `DesignArchitectureTest` : ni fournisseur externe, ni Tailwind, ni URL externe ; aucune requête réseau dans les contrôleurs Stimulus ; aucune couleur en dur hors de `tokens.css` ; blocs sombres identiques ; aucun `|raw` (liste blanche vide) ; aucun style en ligne hors des emails ; pages d'erreur et layout réduit sans composant.
- Exceptions : 4 couleurs de `admin.css` (égales aux jetons `primary` / `on-primary`), `OFL.txt` des polices, `xmlns` des SVG, styles en ligne des emails (palette contrôlée).
- Les deux garde-fous supprimés sont fusionnés dans ce test ; aucune règle perdue selon `verificateur`.
- Compléments : tableau de TVA du détail de commande (5,5 % et 21 %, port ventilé), taux du récapitulatif, étape courante du paiement, bouton de suppression de compte, lien de l'email d'expédition, pastille de chaque `OrderStatus`.
- Aucun défaut du code de production révélé.

## Raison

Lot 12 du plan `docs/architecture/plans/etape-12-design.md`.

## Vérification

`verificateur` : OK. Linters, PHPStan et php-cs-fixer sans erreur ; Unit 246 tests, Validation 71, Integration 273 (7 min 56) ; aucune dépréciation. Functional : 321 tests OK (16 min 03), exécutée par `testeur` et non relancée. Principales règles éprouvées par altération temporaire, annulée ensuite.

Non vérifiés : chaque sous-motif des règles un à un ; contrôle visuel, clavier réel, rendu en `prod`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Reprendre ici ».

## Message de commit proposé

Tests déjà commités par l'humain (`c5b7037`). Pour la fiche et la mémoire :

```
docs: fiche du lot 12 et point de reprise (étape 12)
```
