# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

2026-12-03 16:14, branche `main` : pages familles / instruments et menus ajoutés à CLAUDE.md (§4.1) et PLAN.md (étapes 3, 4, 5, 6, 11, 12). Identifiants en slugs. Prochaine étape : stack Docker (étape 1 de PLAN.md).


## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- 2026-12-03 : clés primaires de `Product`, `Order` et `User` = **slugs** (`VARCHAR`, uniques, non modifiables), pas d'UUID. Panier en session : `[productSlug => quantity]`.
- 2026-12-03 : contenu éditorial = entités `InstrumentFamily` et `Instrument` (slug, texte, image, `position`, `isPublished`), une page par famille et par instrument ; menus (principal + un par famille) générés depuis la base, tout modifiable dans EasyAdmin.


## Points ouverts

- Menus : seulement générés depuis familles / instruments, ou entité `Menu` dédiée pour des menus libres ? À trancher par `architecte` à l'étape 4.
- Fabrication des slugs de `Order` et `User` (pas de nom naturel) : à trancher par `architecte` à l'étape 4.


