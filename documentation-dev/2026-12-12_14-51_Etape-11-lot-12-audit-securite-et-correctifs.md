# Étape 11, lot 12 — audit de sécurité du back-office et correctifs

- **Date** : 2026-12-12 14:51
- **Branche** : feature/11-lasts-lots

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, contrôle de M1 / M2 dans le code, choix des correctifs avec l'humain, rédaction de la fiche et du point de reprise |
| auditeur-securite | opus (Opus 5.5) | audit en lecture seule : 0 critique, 0 haute, 2 moyennes (M1, M2), 5 basses ; `composer audit` sans vulnérabilité ; EasyAdmin installé en v5.11.0 |
| dev-symfony | sonnet (Sonnet 5.5) | correctifs M1, M2, B1, B2 et tests d'accès ; 492 tests ciblés OK (7 min 30) |
| verificateur | haiku (Haiku 5.5) | **OK** : linters (test et prod), config Monolog prod contrôlée, PHPStan, php-cs-fixer, suite PHPUnit complète (836 tests, 5397 assertions, 26 min 33 s) |

**Échecs et reprises** : aucun. (`dev-symfony` a corrigé en cours de mission 3 erreurs de `AdminRoleManagerTest` dues à la nouvelle signature de `grant()`.)

## Fichier(s) modifié(s)

- `templates/bundles/EasyAdminBundle/flash_messages.html.twig` — créé
- `config/packages/monolog.yaml` — modifié
- `src/Security/AdminRoleManager.php` — modifié
- `src/Inventory/StockAdjuster.php` — modifié
- `src/Admin/AdminOrderTransitioner.php` — modifié
- `src/Gdpr/AccountAnonymizer.php` — modifié
- `src/Controller/Admin/UserCrudController.php` — modifié
- `src/Command/AdminRoleCommand.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/Instrument.php` — modifié
- `src/Entity/InstrumentFamily.php` — modifié
- `src/Entity/MenuItem.php` — modifié
- `tests/Functional/Admin/AccesAdminTest.php` — modifié
- `tests/Functional/Admin/StockAdminTest.php` — modifié
- `tests/Integration/Admin/AdminRoleManagerTest.php` — modifié
- `tests/Integration/Admin/JournalAdminTest.php` — créé
- `tests/Validation/ValidationTest.php` — modifié
- `documentation-dev/2026-12-12_14-51_Etape-11-lot-12-audit-securite-et-correctifs.md` — créé
- `.claude/MEMORY.md` — modifié

Le code, la configuration, le gabarit, `AccesAdminTest` et une première version de `ValidationTest` ont été commités par l'humain dans `9419c77` ; restent à commiter : `StockAdminTest`, `AdminRoleManagerTest`, `JournalAdminTest`, `ValidationTest` (complément), la fiche et la mémoire.

## Résumé des changements

- **M1 — XSS par les flashes** : EasyAdmin affiche `{{ flash_message|raw }}` et `ProductCrudController` y injectait le nom saisi du produit. Gabarit surchargé dans `templates/bundles/EasyAdminBundle/`, message échappé ; test : produit `<script>x</script>` → `&lt;script&gt;` dans le flash.
- **M2 — traçabilité admin en prod** : canal Monolog `admin` (handler `stream` `php://stderr`, `info`, JSON), exclu du `fingers_crossed` (`channels: ["!deprecation", "!admin"]`) ; branché sur `AdminRoleManager`, `StockAdjuster`, `AdminOrderTransitioner`, `AccountAnonymizer` ; `grant(User $target, ?User $actor)` (acteur ou `'console'`) ; anonymisation par un admin journalisée (UUID cible et acteur, jamais d'email), pas celle demandée par le titulaire ; `JournalAdminTest` (`TestHandler`).
- **B1 — images** : `maxPixels: 25_000_000` sur les trois entités ; tests de rejet (SVG, SVG renommé, texte renommé, PNG 6000×5000).
- **B2 — URL de menu** : chemin interne `^/[^\s\\\x00-\x1f\x7f]*$` (refuse `/\evil.example`, espaces, contrôles) ; cas dans `ValidationTest`.
- **Accès** : `AccesAdminTest` couvre commandes, utilisateurs, zones, pays (index et « nouveau ») et `autocomplete` / `render-filters` des 9 CRUD (anonyme → `/connexion`, `ROLE_USER` → 403).
- Non retenus pour l'étape (points ouverts) : email dans le journal `debug` du `ContextListener` vidé par le `fingers_crossed` ; aggravation de B3 (adresse et numéro de suivi dans les emails en échec de `messenger_messages`) ; en-têtes HTTP (`X-Frame-Options` / `frame-ancestors`, `nosniff` sur `/uploads`) ; `trusted_hosts` / `trusted_proxies` ; 2FA, filtrage IP, ré-authentification et session courte sur `/admin`.

## Raison

Lot 12 du plan `docs/architecture/plans/etape-11-back-office.md` ; correctifs choisis par l'humain : M1, M2, B1, B2 et tests d'accès.

## Vérification

`verificateur` : **OK** — 836 tests, 5397 assertions, EXIT 0 ; `lint:container` en test et en prod ; handler `admin` présent et exclu de `main` en prod ; PHPStan sans erreur ; php-cs-fixer 0 fichier.

## Mémoire

`.claude/MEMORY.md` mis à jour : « Point de reprise » (lot 12 fait, EasyAdmin 5.11.0), « Points ouverts » (constats d'audit reportés).

## Message de commit proposé

```
test: tests des correctifs d'audit (flash échappé, journal admin, images) ; docs: fiche du lot 12 (étape 11) et point de reprise
```
