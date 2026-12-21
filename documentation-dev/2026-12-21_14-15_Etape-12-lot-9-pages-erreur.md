# Étape 12, lot 9 : pages d'erreur

- **Date** : 2026-12-21 14:15
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | lecture du plan (lot 9) et du layout minimal, brief, contrôle du CSS servi et des processus PHPUnit, rédaction de la fiche |
| dev-symfony | sonnet | gabarits d'erreur 403 / 404 / générique, `error.css`, test d'intégration et garde-fou d'architecture ; Unit (233) et `PagesErreurTest` (4) OK |
| verificateur | haiku | lints, PHPStan, php-cs-fixer, contrôles statiques, rendu `/_error/{404,403,500}`, Unit, `PagesErreurTest`, `tests/Functional` entier (317 tests, 9 min 23) : OK |

**Échecs et reprises** : aucun. (Le compte rendu de `dev-symfony` affirmait que le CSS servi était l'ancien : contrôlé par la session principale, `app.css` servi importe bien `pages/error.css`.)

## Fichier(s) modifié(s)

- `templates/bundles/TwigBundle/Exception/error.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error404.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error403.html.twig` — créé
- `assets/styles/pages/error.css` — créé
- `assets/styles/app.css` — modifié
- `tests/Integration/PagesErreurTest.php` — créé
- `tests/Unit/Architecture/PagesErreurSansComposantTest.php` — créé
- `documentation-dev/2026-12-21_14-15_Etape-12-lot-9-pages-erreur.md` — créé
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- `error.html.twig` (500 et autres codes) étend `layout/minimal.html.twig` : carte centrée, code en mono (`aria-hidden`, le sens est porté par le `h1`), un seul `h1`, texte, boutons « Retour à l'accueil » (`app_home`) et « Voir le catalogue » (`app_product_index`, `/produits`) ; affiche `status_code`, jamais le message ni la trace de l'exception.
- `error404` (« Page introuvable », code en `secondary`) et `error403` (« Accès refusé », code en `error` comme la 500 : blocage) étendent `@Twig/Exception/error.html.twig` et ne surchargent que des blocs.
- Bloc `flashes` surchargé à vide sur les pages d'erreur (pas de démarrage de session) ; `minimal` et `_skeleton` inchangés.
- `error.css` : jetons de la charte seulement, mobile d'abord, boutons en ligne dès 768 px.
- `PagesErreurTest` (`KernelTestCase`, sans base) : rendu de 404, 403, 500, 503 par le service `twig` ; `h1`, liens `/` et `/produits`, absence de navigation, de « Exception », de « Stack trace » et du `status_text`.
- `PagesErreurSansComposantTest` : les trois gabarits d'erreur, `layout/minimal.html.twig` et `layout/_footer.html.twig` (hors commentaires Twig) ne contiennent ni `twig:Menu`, ni `component(`, ni `CartCounter`, ni `|raw`, ni `exception`.

## Raison

Lot 9 du plan `docs/architecture/plans/etape-12-design.md` (ADR 0006) : pages d'erreur au design du site, sans dépendre de la base ni des composants (une 500 peut venir d'une base indisponible).

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig` (54 fichiers), `lint:yaml` (33), PHPStan (248 fichiers, aucune erreur), php-cs-fixer (0 sur 258) ; contrôles statiques OK ; `/_error/404`, `/_error/403`, `/_error/500` → codes et `h1` attendus ; `tests/Unit` 233 tests ; `PagesErreurTest` 4 tests ; `tests/Functional` 317 tests, 1238 assertions, 9 min 23, sans dépréciation. Non vérifié : rendu réel en `prod` (en dev, une URL inexistante affiche la page de débogage), contrôle visuel au navigateur (lot 10).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » mis à jour (lot 9 fait, prochaine action lot 10, reports).

## Message de commit proposé

```
feat: pages d'erreur 403, 404 et 500 en carte centrée, sans composant ni requête Doctrine (étape 12, lot 9) ; docs: fiche du lot 9 et point de reprise
```
