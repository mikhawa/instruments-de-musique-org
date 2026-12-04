# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-04 10:53, branche `feature/04-datas-models` : étape 4 terminée, 8 entités + enum `OrderStatus` + migration initiale appliquée (vérifié par `verificateur`). Prochaine étape : données de démo (étape 5 de PLAN.md).


## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- 2026-12-03 : périmètre = **tous les instruments de musique**, classés par familles. Public cible : passionnés de musique et personnes cherchant des informations sur des instruments ; vente d'instruments rares. Langues futures : anglais, espagnol, portugais.
- 2026-12-03 : clés primaires = **slugs** (`VARCHAR`, uniques, non modifiables) pour `InstrumentFamily`, `Instrument`, `Menu`, `Product` ; **UUIDv7** pour `Order` et `User`. Panier en session : `[productSlug => quantity]`.
- 2026-12-03 : contenu éditorial = entités `InstrumentFamily` et `Instrument` (slug, texte, image, `position`, `isPublished`), une page par famille et par instrument ; tout modifiable dans EasyAdmin.
- 2026-12-03 : menus = entités à part `Menu` / `MenuItem` (cible famille, instrument ou URL libre), un menu principal et au moins un par famille.
- 2026-12-04 : Docker de dev — variables Compose préfixées `DEV_` et surchargées via `.env.docker` (non versionné, modèle `.env.docker.dist`), le `.env` racine restant à Symfony ; MariaDB publiée sur le port hôte 3307 (3306 réservé par Windows) ; conteneur php en utilisateur `app` UID/GID 1000.
- 2026-12-04 : modèle de données (ADR 0001, `docs/architecture/database-schema.md`) — slugs PK `VARCHAR(150)` sans `readonly`, setter à usage unique (`LogicException`) + `SlugField` EasyAdmin à la création seulement ; UUIDv7 générés au constructeur, type `uuid` → `BINARY(16)` sur MariaDB 11.4 (DBAL 4.6, pas de type natif) ; `MenuItem` / `OrderItem` en `INT AUTO_INCREMENT` ; table `orders`.
- 2026-12-04 : `MenuItem` = 3 cibles nullables (famille, instrument, URL) avec « exactement une » par `Assert\Callback` + `CHECK` SQL ajouté à la main dans la migration ; suppressions : RESTRICT sur familles / instruments référencés et `Order → User`, CASCADE `Menu → MenuItem` et `Order → OrderItem`, SET NULL `Product → Instrument` et `OrderItem → Product`.
- 2026-12-04 : montants / stocks / quantités en `INT UNSIGNED` (suffixe `InCents`) ; `OrderItem` en `readOnly` + propriétés `readonly`, fabrique `fromProduct()` ; mapping Vich `products` en `delete_on_update/remove: false` (images des snapshots conservées) ; `Order.status` en `enumType` `OrderStatus`, `setStatus()` `@internal` réservé au `MethodMarkingStore` du workflow.
- 2026-12-04 : squelette Symfony — `APP_SECRET` vide dans `.env` (versionné), valeur de dev dans `.env.local` ; fichiers compose des recettes Flex supprimés (seul notre `compose.yaml` fait foi) ; `declare(strict_types=1);` ajouté aux fichiers PHP générés, sauf ceux réécrits par Flex (`config/bundles.php`, `config/reference.php`, `importmap.php`).
- 2026-12-04 : bundles — Vich et Liip enregistrés à la main (recettes contrib ignorées par Flex) ; Liip en driver `gd` avec `thumb_small` / `thumb_medium` ; sanitizer `app.rich_text` pour les textes riches de l'admin ; workflow `order_process` différé jusqu'à l'entité `Order`.


## Points ouverts

- Images Docker `mailpit` en `latest` : à épingler sur une version précise avant la CI.
- MariaDB publiée sur toutes les interfaces de l'hôte (le préfixe `127.0.0.1:` posait problème sous Docker Desktop) : à resserrer si nécessaire.
- Dashboard EasyAdmin à créer (`make:admin:dashboard`) avec les premiers CRUD.
- Modèle (ADR 0001) — non tranchés : adresses de livraison / facturation, TVA (HT/TTC) et frais de port, devise (EUR implicite), commande sans compte (`Order.user` non nul), numéro de commande lisible, `paymentReference` (étape 10), anonymisation RGPD, slugs traduits, nettoyage des images produits orphelines.
- La base de test devra être construite par les migrations (sinon le `CHECK` de `menu_item` n'existe pas).
