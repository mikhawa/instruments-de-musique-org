# Étape 6 — Front public : familles, instruments, menus et catalogue

- **Date** : 2026-12-04 16:00
- **Branche** : feature/06-first-front-view

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, mise à jour de la mémoire et de PLAN.md |
| dev-symfony | sonnet | layout, contrôleurs, composant `Menu`, filtre `money`, méthodes de repositories, templates, CSS ; URLs vérifiées en curl |
| testeur | sonnet | 25 tests (fonctionnels front public + unitaires `money`) ; aucun bug de production trouvé |
| verificateur | haiku | SUCCÈS : 187 tests, lints OK, contrôles statiques OK |

**Échecs et reprises** : aucun. Note : un commit humain « 47bca78 first templates » est intervenu pendant le travail de `dev-symfony` ; il contient déjà les fichiers de production sauf `config/routes.yaml`.

## Fichier(s) modifié(s)

- `config/routes.yaml` — modifié (import des routes LiipImagine, requis par `imagine_filter`)
- `assets/styles/app.css` — modifié
- `assets/app.js` — modifié
- `templates/base.html.twig` — modifié
- `src/Controller/HomeController.php` — créé
- `src/Controller/FamilyController.php` — créé
- `src/Controller/InstrumentController.php` — créé
- `src/Controller/ProductController.php` — créé
- `src/Twig/Components/Menu.php` — créé
- `src/Twig/MoneyExtension.php` — créé
- `src/Repository/InstrumentFamilyRepository.php` — modifié
- `src/Repository/InstrumentRepository.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/MenuRepository.php` — modifié
- `templates/components/Menu.html.twig` — créé
- `templates/partials/_image.html.twig` — créé
- `templates/home/index.html.twig` — créé
- `templates/family/show.html.twig` — créé
- `templates/instrument/show.html.twig` — créé
- `templates/product/_list.html.twig` — créé
- `templates/product/index.html.twig` — créé
- `templates/product/show.html.twig` — créé
- `tests/Functional/FrontPublicTest.php` — créé
- `tests/Unit/MoneyExtensionTest.php` — créé
- `PLAN.md` — modifié (étape 6 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Routes : `/`, `/familles/{slug}`, `/instruments/{slug}`, `/produits`, `/produits/{slug}` ; contrôleurs maigres, filtrage (publié, tri par position) dans les repositories.
- Contenu non publié ou slug inconnu → 404 ; instrument publié d'une famille non publiée → 404.
- Composant `<twig:Menu slug="..."/>` : une requête avec jointures, entrées publiées triées, entrées vers un contenu non publié masquées, menu absent / non publié → rien. Menu `principal` dans le layout, menu de la famille (`Menu.family`) sur les pages famille et instrument.
- Textes riches via `sanitize_html('app.rich_text')`, aucun `|raw`.
- Filtre Twig `money` (centimes `int` → « 19,99 € », arithmétique entière) ; prix TTC via `Product::getPriceInclVatInCents()` (`App\Pricing\Vat`).
- Images : `vich_uploader_asset` + `imagine_filter('thumb_medium')`, rien si pas d'image.
- Tests : pages, 404, menus (ordre, masquage), sanitize (`<script>`, `onerror`), menu par famille de `DemoStory`, filtre `money`.

## Raison

Étape 6 de PLAN.md : premier front public éditorial et catalogue.

## Vérification

`verificateur` : OK — 187 tests / 3378 assertions, `lint:container`, `lint:twig`, `lint:yaml` OK ; `strict_types` présent, aucun `|raw`, aucun `float` pour un montant.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, Décisions, Points ouverts.

## Message de commit proposé

```
feat: front public (accueil, familles, instruments, menus, catalogue) avec composant Menu, filtre money et tests fonctionnels
```
