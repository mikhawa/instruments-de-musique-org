# Étape 5 — Données de démo (factories, story, images)

- **Date** : 2026-12-04 12:13
- **Branche** : feature/05-demo-datas

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, brief, rédaction de la fiche et de la mémoire |
| testeur | sonnet | factories manquantes, story de démo, images placeholder GD, test d'intégration de la story — terminé |
| verificateur | haiku | tests, lints, schéma, migrations, double `doctrine:fixtures:load -n`, contrôles statiques — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Story/DemoCatalogue.php` — créé
- `src/Story/DemoStory.php` — créé
- `src/Story/AppStory.php` — supprimé
- `src/DataFixtures/AppFixtures.php` — modifié
- `src/Factory/UserFactory.php` — modifié
- `src/Factory/MenuItemFactory.php` — créé
- `src/Factory/AddressFactory.php` — créé
- `src/Factory/ShippingZoneFactory.php` — créé
- `src/Factory/ShippingZoneCountryFactory.php` — créé
- `src/Factory/ShippingRateFactory.php` — créé
- `fixtures/generer-images.php` — créé
- `fixtures/images/families/*.png`, `fixtures/images/instruments/*.png`, `fixtures/images/products/*.png` — créés (43 PNG, ~188 Ko)
- `tests/Integration/DemoStoryTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié

## Résumé des changements

- `doctrine:fixtures:load -n` charge `AppFixtures`, qui délègue à `DemoStory::load()` (le tag `#[AsFixture(name: 'main')]` est conservé pour `foundry:load-fixtures`).
- Catalogue : 6 familles (dont « Instruments électroniques » non publiée), 22 instruments (dont « Viole de gambe » non publié), textes HTML en français centralisés dans `DemoCatalogue`.
- Menus : `principal` (une entrée par famille + une URL libre) et un `menu-<famille>` par famille publiée ; entrées vers du contenu non publié pour tester le masquage.
- 15 produits (un non publié), TVA 2100 sauf partitions (600) et cours numérique (0), clarinette en rupture (stock 0).
- Comptes de démo : `admin@example.test` / `admin-demo-2026` (ROLE_ADMIN), `client@example.test` / `client-demo-2026` avec une adresse à Bruxelles (mots de passe de dev, hachés).
- Port : zones Benelux, France, reste UE (10 pays, 9 paliers, port offert au dernier palier).
- Images placeholder générées par GD (`docker compose exec php php fixtures/generer-images.php`), versionnées dans `fixtures/images/` et copiées dans `public/uploads/` (non versionné) au chargement.
- 8 tests d'invariants dans `DemoStoryTest` (chargent la story sur la base de test et copient les images).
- Pas de commandes de démo : le workflow `order_process` n'est pas encore configuré.

## Raison

Étape 5 de PLAN.md : données réalistes réutilisables par les tests et la démo, avec les cas limites des étapes suivantes (404, masquage des menus, rupture de stock, plusieurs taux de TVA, port gratuit).

## Vérification

Verdict de `verificateur` : **OK** — 162 tests / 3293 assertions (concurrence comprise), lint conteneur / Twig / YAML OK, `doctrine:schema:validate` OK, migrations à jour, `doctrine:fixtures:load -n` OK deux fois de suite, `strict_types` présent, aucun float, aucun `setStatus()`, aucun secret.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, Décisions (données de démo), À faire (story de commandes de démo).

## Message de commit proposé

```
feat: données de démo (factories, story, menus, produits, images placeholder) et test d'intégration de la story
```
