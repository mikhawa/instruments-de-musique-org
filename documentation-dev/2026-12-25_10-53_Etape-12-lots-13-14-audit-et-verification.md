# Étape 12, lots 13 et 14 : audit de sécurité, correctifs et vérification complète

- **Date** : 2026-12-25 10:53
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| auditeur-securite | opus (Opus 5.6) | audit de `ccca8ec..HEAD`, 57 pages rendues : 0 critique, 0 haute, 0 moyenne, 3 basses (antérieures à l'étape) |
| dev-symfony | sonnet (Sonnet 5.6) | correctifs B1 et B3, tests, contrôle dans Chromium : OK |
| verificateur | haiku (claude-haiku-5-5) | lot 14 : linters, quatre suites PHPUnit, revue du plan, captures : OK |
| session principale | opus (claude-opus-5-6) | briefs, relecture du diff et de six captures, fiche, mémoire |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `config/packages/asset_mapper.yaml` — modifié
- `templates/admin/action/post_csrf.html.twig` — modifié
- `assets/admin.js` — modifié
- `tests/Unit/Architecture/DesignArchitectureTest.php` — modifié
- `tests/Functional/Admin/CommandeAdminTest.php` — modifié
- `tests/Functional/Admin/UtilisateurAdminTest.php` — modifié
- `tests/Functional/Admin/ImportmapSansRessourceExterneTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-25_10-53_Etape-12-lots-13-14-audit-et-verification.md` — créé

## Résumé des changements

- **B1** : `importmap_polyfill: false`. Le script de repli `es-module-shims` (`ga.jspm.io`) n'est plus émis, ni sur le site public ni dans `/admin`. Les navigateurs sans importmap (avant Safari 16.4, Firefox 108, Chrome 89) n'ont plus de JavaScript.
- **B3** : la confirmation des actions admin passe de `onsubmit` en ligne à `data-confirm` et un écouteur dans `admin.js` ; règle d'architecture interdisant les gestionnaires `on…=` dans les gabarits.
- **Reportés à l'étape 13** (décision de l'humain) : B2, images distantes admises dans les textes riches (`html_sanitizer.yaml`) ; CSP et en-têtes HTTP.
- **Préalable à la CSP (P1)** : `script-src 'self' 'nonce-…'` casse le JavaScript, car AssetMapper transforme les imports CSS depuis JavaScript en modules `data:` (`assets/app.js`, `assets/admin.js`, `assets/controllers.json`). Solution testée : charger ces feuilles par `<link>`. Ne pas autoriser `data:` dans `script-src`.
- **Conformes** : cookie de thème, échappement, CSRF, `composer audit` et `importmap:audit`, pages d'erreur en `prod` (rendu réel, base disponible et injoignable, sans fuite ; 403 vue en dev seulement).

## Raison

Lots 13 et 14 du plan `docs/architecture/plans/etape-12-design.md` ; aucune ressource externe (ADR 0006) et confirmations conservées sous une future CSP.

## Vérification

`verificateur` : OK. Linters, `debug:asset-map`, PHPStan et php-cs-fixer sans erreur ; Unit 247 tests, Validation 71, Integration 273 (8 min 07), Functional 325 (10 min 36), soit 916 tests, aucune dépréciation. Aucun changement dans les entités, le domaine ni les migrations depuis `ccca8ec`. 240 captures : aucun débordement ni ressource externe ; erreurs console sur les seules pages d'erreur, dont le statut HTTP est voulu.

Chromium : message affiché une seule fois pour « Annuler », « Anonymiser », « Promouvoir », aucun POST en cas de refus.

Limite : sans `admin.js` (navigateur trop ancien, clic avant son chargement), l'action part sans confirmation, anonymisation comprise. Page de confirmation côté serveur à envisager à l'étape 13.

Non vérifiés : 234 captures non ouvertes ; « Retirer le rôle administrateur » dans un navigateur ; Firefox et Safari ; clavier réel ; clients de messagerie ; cookie `Secure` en HTTPS et `prod` derrière nginx.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « Reprendre ici », « Points ouverts ».

## Message de commit proposé

```
fix: désactive le polyfill importmap externe et remplace le onsubmit en ligne des actions admin
docs: fiche des lots 13 et 14 et point de reprise (étape 12)
```
