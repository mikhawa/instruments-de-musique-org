# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-03 16:24, branche `feature/00-etape-0` : étape 0 de PLAN.md terminée (périmètre, public cible, langues). Entités `Menu` / `MenuItem` et UUIDv7 pour `Order` / `User` déjà reportés. Prochaine étape : stack Docker (étape 1 de PLAN.md).


## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- 2026-12-03 : périmètre = **tous les instruments de musique**, classés par familles. Public cible : passionnés de musique et personnes cherchant des informations sur des instruments ; vente d'instruments rares. Langues futures : anglais, espagnol, portugais.
- 2026-12-03 : clés primaires = **slugs** (`VARCHAR`, uniques, non modifiables) pour `InstrumentFamily`, `Instrument`, `Menu`, `Product` ; **UUIDv7** pour `Order` et `User`. Panier en session : `[productSlug => quantity]`.
- 2026-12-03 : contenu éditorial = entités `InstrumentFamily` et `Instrument` (slug, texte, image, `position`, `isPublished`), une page par famille et par instrument ; tout modifiable dans EasyAdmin.
- 2026-12-03 : menus = entités à part `Menu` / `MenuItem` (cible famille, instrument ou URL libre), un menu principal et au moins un par famille.


## Points ouverts



