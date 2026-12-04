# Étape 3 — Installation des bundles

- **Date** : 2026-12-04 10:40
- **Branche** : feature/03-installations-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, mise à jour de MEMORY.md et PLAN.md |
| dev-symfony | sonnet | installation et configuration minimale des bundles ; OK |
| verificateur | haiku | lints, fixtures, sanitizer, Liip, HTTP : ÉCHEC (`strict_types` manquant dans 2 fichiers de recettes) |
| dev-symfony | sonnet | ajout de `declare(strict_types=1);` dans `AppFixtures.php` et `AppStory.php` ; OK |
| verificateur | haiku | revérification complète : OK |

**Échecs et reprises** : première passe de `verificateur` en ÉCHEC (`declare(strict_types=1);` absent de `src/DataFixtures/AppFixtures.php` et `src/Story/AppStory.php`, générés par les recettes) ; renvoi à `dev-symfony`, corrigé, revérification OK.

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié (généré)
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `config/packages/html_sanitizer.yaml` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/packages/twig_component.yaml` — créé
- `config/packages/vich_uploader.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- Versions : vich/uploader-bundle 3.0.0, liip/imagine-bundle 2.19.0, easycorp/easyadmin-bundle 5.10.4, symfony/ux-twig-component 3.8.0, symfony/ux-live-component 3.8.1, symfony/ux-turbo 3.8.0 (déjà présent via webapp), symfony/workflow 7.4.24, symfony/html-sanitizer 7.4.25 ; en dev : doctrine/doctrine-fixtures-bundle 4.3.1, zenstruck/foundry 2.17.1.
- Recettes contrib de Vich et Liip ignorées par Flex : bundles enregistrés à la main et configs écrites manuellement.
- Vich : `db_driver: orm`, aucun mapping (viendront avec les entités).
- Liip : driver `gd`, filter_sets `thumb_small` (150×150) et `thumb_medium` (400×300), mode outbound, qualité 80.
- HTML Sanitizer : sanitizer `app.rich_text` (`allow_safe_elements: true`) ; filtre Twig `sanitize_html` disponible.
- Workflow : `framework.workflows` vide ; `order_process` sera défini avec l'entité `Order`.
- Pas de Dashboard EasyAdmin (la recette n'en crée pas).
- `compose.yaml` inchangé ; `public/uploads/` et `public/media/` déjà ignorés par git.

## Raison

Étape 3 de PLAN.md : disposer de toute la stack applicative avant la modélisation des données (étape 4).

## Vérification

`verificateur` : **OK** après reprise (lint:container, lint:twig, lint:yaml, PHPUnit sans test, `doctrine:fixtures:load -n`, `debug:twig` → `sanitize_html` présent, filter_sets Liip présents, HTTP 404 « Welcome to Symfony! », `compose.yaml` inchangé, `strict_types` présent).

## Mémoire

`.claude/MEMORY.md` mis à jour (Point de reprise, À faire, Décisions, Points ouverts).

## Message de commit proposé

```
feat: installation des bundles (Vich, Liip, EasyAdmin 5, UX, Workflow, HTML Sanitizer, Fixtures, Foundry)
```
