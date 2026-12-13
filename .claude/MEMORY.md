# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-13 11:57, branche `feature/12-design-level-01`. **Étape 12 : lots 1 à 3 faits et commités (`53b1fb7`, `e227e2e`, `dc2b204`), `verificateur` OK.**

- Plan `docs/architecture/plans/etape-12-design.md` (15 lots), ADR 0006 ; **décidé par l'humain le 2026-12-13** : CSS simple, écarts de la charte §9 acceptés, valeurs par défaut des questions 1 à 5 du plan (nom « Instruments de musique », logotype texte + favicon actuel, pas de `/familles`, en-tête complet sauf erreurs, pas de recherche / tri / filtres) ; questions 6 à 8 (exemption du cookie, mentions légales, réassurance) hors étape.
- Lot 1 : `assets/styles/{tokens,fonts,base,layout,legacy}.css` + polices WOFF2 dans `assets/fonts/` (Fontsource, OFL). `legacy.css` = anciennes règles transitoires, à vider au fil des lots 3 à 9. Lot 12 : le test « aucune URL externe » doit exclure `assets/fonts/*/OFL.txt`.
- Lot 2 : `App\Design\Theme` (enum), `App\Twig\ThemeExtension` (`theme()`), `templates/partials/_theme_toggle.html.twig`, `assets/controllers/theme_controller.js`, `assets/styles/components.css` ; 299 tests fonctionnels OK. Bascule non vérifiée au navigateur.
- Lot 3 : `templates/layout/{_skeleton,_header,_footer,minimal}.html.twig`, flashes centralisés (`partials/_flashes.html.twig`), icônes `assets/icons/` via `{{ source('@icons/…') }}`, navigation mobile `nav_controller.js`, `Menu::isCurrent()` (`aria-current`) ; 305 tests fonctionnels OK. `.flash*` des composants Live stylés dans `alerts.css` jusqu'aux lots 6 / 7. À l'audit (lot 13) : repli `es-module-shims` de `importmap()` chargé depuis `ga.jspm.io`.
- Leçon : un sous-agent a lancé deux `phpunit` (dont un en `&`) → reset Foundry en échec ; dans les briefs, exiger une exécution au premier plan, jamais en arrière-plan.
- Fiches du jour : `documentation-dev/2026-12-13_10-38_*`, `_10-53_*`, `_11-09_*`, `_11-31_*`, `_11-57_Etape-12-lot-3-layout.md`.

Prochaine action : **lot 4** (composants CSS : boutons, cartes, puces, pastilles, fiche technique ; thème de formulaire Twig unique, bordure `outline`, erreurs `aria-describedby` ; compléter `alerts.css`) par `dev-symfony`, puis `verificateur`, sur « go » de l'humain.

Précédent : 2026-12-12 20:31, branche `feature/12-design-before-quality`. **Étape 11 terminée** (plan en 14 lots `docs/architecture/plans/etape-11-back-office.md`, ADR 0005) : back-office `/admin` — CRUD familles / instruments / menus / entrées, produits (+ « Ajuster le stock »), livraison (zones, tarifs, pays), commandes en lecture seule (« Expédier », « Annuler »), utilisateurs (rôle admin, anonymisation) ; garde-fous d'architecture (`tests/Unit/Architecture/AdministrationArchitectureTest.php`) ; audit (lot 12) et correctifs : flashes EasyAdmin échappés, canal Monolog `admin`, `maxPixels`, URL de menu durcie ; guide `docs/admin/back-office.md` ; CLAUDE.md §4.2 bis et PLAN.md à jour. Dernière suite complète OK le 2026-12-12 : 836 tests, 27 min. Étape 11 fusionnée dans `main` (PR #6, `ccca8ec`). **Prochaine action : étape 12** de `PLAN.md` (design du site public, branche `feature/12-design-before-quality`) ; ensuite étape 13 (qualité, sécurité, `docs/architecture/overview.md`) puis étape 14 (CI PHPUnit + préproduction). Renumérotation décidée par l'humain le 2026-12-12. Design dessiné dans Google Stitch (projet « instruments-de-musique.net », id `17688454438812429589`, serveur MCP `stitch` déjà connecté) : charte « Résonance » + 8 écrans ; référence visuelle seulement (pas de copie du HTML Tailwind / CDN) ; choix CSS simple ou Tailwind encore ouvert (recommandation : CSS simple). Décidé par l'humain le 2026-12-12 : deux thèmes, clair (white mode) et sombre (dark mode), palettes `light` / `dark` de la charte Stitch ; thème choisi mémorisé dans un **cookie** (lu par Twig au rendu serveur, pas de flash ; valeur en liste blanche ; sans cookie, `prefers-color-scheme`). Repères EasyAdmin 5.11.0 : `MenuItem::linkTo(XxxCrudController::class, …)` (pas de `linkToCrud()`) ; associations en autocomplétion postées sous `Entité[assoc][autocomplete]=<slug>` ; jeton de suppression `ea-delete-<FQCN du contrôleur>` ; actions POST via `templates/admin/action/post_csrf.html.twig` (préfixe de jeton en `data-csrf-prefix`) ; filtres maison sous `src/Admin/Filter/`.

Étape 10 terminée (plan `docs/architecture/plans/etape-10-paiement.md`, ADR 0004, 539 tests). Rappels : toute commande payée en test ou en démo passe par `pay` avec un `PaymentResult` (montant TTC + `EUR`, sinon `LogicException` / CHECK SQL) ; chaque `pay` décrémente le stock ; emails comptés dans `messenger_messages` en test (`tests/Support/LitLesEmailsEnFile.php`) ; `docker compose restart worker` après modification du code ou des gabarits d'email ; limiteurs `commande` / `paiement_factice` (10/h, 1000 en test).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [x] Étape 9 (plan `docs/architecture/plans/etape-09-commande.md`) : lots 1 à 8 faits, `verificateur` OK
- [x] Étape 10 — paiement factice (lots 1 à 10, audit et correctifs, `verificateur` OK)
- [x] Étape 11 — back-office EasyAdmin (lots 1 à 14, audit et correctifs, `verificateur` OK)
- [x] Story de commandes de démo (lot 6 de l'étape 9) ; commandes payée / expédiée ajoutées (lot 6 de l'étape 10)
- [x] Rédiger `docs/devops/docker-setup.md` (étape 10)
- [ ] Rédiger `docs/architecture/overview.md` — agent `redacteur-docs`
- [x] CI GitHub Actions « Qualité » (PHPStan + php-cs-fixer) — non encore exécutée sur GitHub
- [ ] Compléter la CI : PHPUnit + MariaDB + migrations, puis préproduction

## Décisions

Journal complet : `.claude/memoire/decisions.md` (à lire quand la tâche touche un choix déjà tranché) ; détail dans les ADR `docs/architecture/decisions/`. Repères à garder en tête :

- Dépôt Git en **SHA-256** : `actions/checkout` échoue ; toute CI fait un checkout manuel (`git init --object-format=sha256`, fetch `--depth=1`, en PR `refs/pull/N/head`) — voir `.github/workflows/qualite.yml`.
- Comptes de dev (fixtures) : `admin@example.test` / `admin-demo-2026` et `client@example.test` / `client-demo-2026`.
- `APP_SECRET` vide dans `.env`, valeur de dev dans `.env.dev` (versionné, dev seulement).
- Jamais de commande persistée en `cart` ; toute commande payée (test, démo) passe par `pay` avec un `PaymentResult`.
- Admin : `#[IsGranted('ROLE_ADMIN')]` sur chaque CRUD, chemins français par `#[AdminRoute]`, `BATCH_DELETE` désactivée, slugs / stock / code pays à la création seulement, prix par `EuroCentsType` (jamais `MoneyField`), transitions via `AdminOrderTransitioner` (jamais `pay` / `refund`).

## Points ouverts

- Authentification (audit étape 7) : vérification de l'email à l'inscription et parcours neutre (pas d'énumération par « email déjà utilisé ») ; égalisation du temps de réponse à la connexion (hash factice) ; `trusted_proxies` / `trusted_hosts` avant la préproduction ; « mot de passe oublié », changement de mot de passe, `remember_me` ; pas de fixtures en préproduction. (Vrai test 403 sur `/admin` : soldé au lot 5 de l'étape 11 ; `AuthentificationTest` et `AccesAdminTest` le couvrent tous deux, doublon sans gravité.)

- Panier : le compteur d'en-tête (`CartService::count()`) lit la session sans base, il peut compter un produit dépublié jusqu'au prochain affichage du panier ; les entrées de session invalides sont ignorées mais pas effacées tant qu'aucune écriture n'a lieu. Sans gravité.

- nginx résout `php:9000` une seule fois au démarrage : si le conteneur `php` est recréé (nouvelle IP), nginx renvoie 502 (vu le 2026-12-05, IP reprise par `worker`) → `docker compose restart nginx` ; correctif durable à faire par `devops` (`resolver 127.0.0.11` + variable dans `fastcgi_pass`).
- PHPUnit figé sans erreur (2026-12-07, lot 7) : deux exécutions ciblées se sont arrêtées sans résumé (processus en `poll` sur la connexion MariaDB, ~398e puis ~478e test sur 585) ; `ps` n'existe pas dans le conteneur `php` (lister `/proc/*/cmdline`) ; pour un long run, sortie redirigée dans le conteneur (`> /tmp/x.log 2>&1`) plutôt que via le client `docker exec`. Cause non établie ; non reproduit le 2026-12-11 (suite complète OK après redémarrage de la stack, sortie redirigée dans le conteneur).
- Tests : suite complète ≈ 9 min depuis l'étape 10, ≈ 18 min mesurées au lot 5 de l'étape 11 (665 tests), ≈ 36 min au lot 11 (757 tests) ; `PaiementConcurrenceTest` (groupe `concurrence`, deux processus, attente de 3 s) à surveiller en CI.
- Audit étape 10 (lot 8, 2026-12-05) — non retenus pour l'étape, à traiter plus tard : `framework.trusted_hosts` avant la préproduction (M1, complément) ; **B3** données personnelles des emails sérialisés dans `messenger_messages` (transport `failed`) sans purge RGPD → purge périodique à prévoir ; **B4** worker en `-vv` à retirer hors dev ; **B5** collision (`payment_gateway`, `payment_reference`) → 500 au flush : le futur handler de webhook Stripe doit vérifier la référence avant la transition ; **M3 complément** plafond de commandes `pending_payment` ouvertes par compte et vérification de l'email avant le premier checkout ; page `/commande/{id}/paiement` encore affichée en `prod` non autorisée (refus 503 au clic seulement) ; **I4 / I6** étape 11 : CRUD EasyAdmin `Order` sans écriture de `status` / champs de paiement (tout via `OrderWorkflow`), et une édition de stock dans l'admin contournerait le `FOR UPDATE` (filet `InsufficientStockException` → 500).
- Audit étape 11 (lot 12, 2026-12-12) — reportés : email (`username`) du journal `debug` de `ContextListener` vidé sur stderr par le `fingers_crossed` en cas d'erreur (exclure le canal `security` ou masquer) ; aggravation de B3 : adresse et numéro de suivi dans les emails d'expédition en échec (`messenger_messages`, non purgés par la purge RGPD) ; en-têtes HTTP (`X-Frame-Options` / CSP `frame-ancestors` sur `/admin`, `nosniff` sur `/uploads`) ; `/admin` : 2FA, filtrage IP, ré-authentification avant promotion, session plus courte ; canal `admin` sur `php://stderr` en prod (rotation à prévoir en préproduction) ; futur `Carrier::trackingUrl()` : test imposant `https` + `rawurlencode`.
- Images Docker `mailpit` en `latest` : à épingler sur une version précise avant la CI.
- MariaDB publiée sur toutes les interfaces de l'hôte (le préfixe `127.0.0.1:` posait problème sous Docker Desktop) : à resserrer si nécessaire.
- EasyAdmin : un champ forgé dans un formulaire CRUD est **ignoré**, pas rejeté (`CrudFormType` en `allow_extra_fields`) ; l'immuabilité des slugs / stock / code pays repose sur leur absence du formulaire d'édition (testé au lot 5). ADR 0005 et plan corrigés le 2026-12-07.
- Modèle — non tranchés : devise (EUR implicite, vérifiée au paiement), slugs traduits, nettoyage des images produits orphelines.
- ADR 0002 — à trancher : TVA OSS (pays de destination) et autoliquidation B2B ; numérotation des factures ; port au poids / volume ; adresse par défaut.
- Délais de conservation RGPD des commandes (`app.gdpr.order_retention_years`, 10 ans par défaut ; `app.gdpr.unpaid_order_retention_months`, 12 mois par défaut pour les commandes jamais payées) : à faire valider par un comptable / juriste.
- Base de test `app_test` : construite par les migrations (Foundry `reset.mode: migrate`) ; droits via `docker/mariadb/initdb/01-grant-test.sh` sur volume neuf (script **sourcé** par l'entrypoint : jamais de `set -eu` dedans, il faisait planter l'init — corrigé le 2026-12-04), GRANT appliqué à la main sur les volumes créés avant ce correctif (à refaire sur chaque poste dont le volume est ancien : refait par l'humain le 2026-12-05 sur un autre poste). **Jamais deux `bin/phpunit` en même temps** (agents, session, humain) : Foundry supprime et recrée `app_test` au démarrage, les exécutions simultanées échouent (`Unknown database`, `doctrine:database:drop` en échec) ; en cas de doute, `docker compose restart php` puis une seule exécution.
- Repositories du front : les collections (instruments d'une famille, entrées d'un menu) sont filtrées par fetch join + `WHERE` ; si l'entité est déjà dans l'identity map, Doctrine renvoie la collection complète (les tests font `EntityManager::clear()`). Sans effet en production (une requête HTTP = un EntityManager neuf), mais à revoir si ces méthodes sont réutilisées ailleurs (préférer des requêtes séparées ou un filtrage `Criteria`).
