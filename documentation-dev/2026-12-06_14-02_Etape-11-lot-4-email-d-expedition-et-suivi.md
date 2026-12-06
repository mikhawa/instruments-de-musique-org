# Étape 11 — lot 4 : email d'expédition, suivi dans « mes commandes », démo

- **Date** : 2026-12-06 14:02
- **Branche** : feature/11-back-office-esayadmin

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Opus 5.5) | orchestration, rédaction de la fiche, point de reprise |
| dev-symfony | sonnet (Sonnet 5.5) | lot 4 du plan (§4.1 à 4.3 et §0.4), fait |
| verificateur | haiku | `tests/Unit`, `tests/Integration` en entier, test fonctionnel « mes commandes », lints, schéma, PHPStan, php-cs-fixer, fixtures : OK |

**Échecs et reprises** : aucun (un échec de `DemoStoryCommandesTest` en première passe — colonne `carrier` non sélectionnée — corrigé par `dev-symfony` dans le même lot)

## Fichier(s) modifié(s)

- `src/Mailer/OrderShippedMailer.php` — créé
- `src/EventSubscriber/OrderShippedSubscriber.php` — créé
- `templates/emails/order_shipped.html.twig` — créé
- `templates/emails/order_shipped.txt.twig` — créé
- `templates/account/orders/show.html.twig` — modifié
- `src/Story/DemoStory.php` — modifié
- `tests/Integration/OrderShippedMailerTest.php` — créé
- `tests/Integration/OrderWorkflowTest.php` — modifié
- `tests/Integration/PaiementWorkflowTest.php` — modifié
- `tests/Unit/Architecture/PaiementUniquePointDEntreeTest.php` — modifié
- `tests/Integration/DemoStoryCommandesTest.php` — modifié
- `tests/Integration/AnonymizeOrderAddressesCommandTest.php` — modifié
- `tests/Functional/CommandesClientFonctionnelTest.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-06_14-02_Etape-11-lot-4-email-d-expedition-et-suivi.md` — créé

Déjà commités par l'humain (`c9f2307`), sauf le dernier correctif de `tests/Integration/DemoStoryCommandesTest.php`, la mémoire et cette fiche.

## Résumé des changements

- `OrderShippedMailer` (modèle `OrderConfirmationMailer`) : contexte scalaire seulement (référence, prénom, date, transporteur, numéro, lien de suivi, articles, adresse, URL absolue de la commande), expéditeur `app.mailer.sender`, envoi Messenger `async` ; aucun email si le compte est anonymisé (log `info`).
- `OrderShippedSubscriber` sur `workflow.order_process.completed.ship`.
- Gabarits HTML et texte sans `|raw` ni montant.
- « Mes commandes » : « Expédiée le … par … » et numéro de suivi (masqué après la purge RGPD) ; lien de suivi seulement si `trackingUrl()` en renvoie un.
- `DemoStory` expédie via `AdminOrderTransitioner::ship()` (Colissimo, `DEMO0000000001FR`) : 3 emails en file au chargement des fixtures.
- Tests cassés par le lot 1 corrigés (§0.4) ; test d'architecture élargi à `OrderShippedMailer`.
- Écarts justifiés : `PaiementWorkflowTest` attend désormais un email de plus à l'expédition (test renommé) ; le test de purge d'une commande expédiée utilise une commande de 2016 (délai légal de 10 ans).

## Raison

Plan de l'étape 11, lot 4 (ADR 0005 §14) : prévenir le client de l'expédition, afficher le suivi et remettre en état les tests après l'exigence du contexte `shipment` sur `ship`.

## Vérification

`verificateur` : **OK** — `tests/Unit` 198 tests / 3342 assertions, `tests/Integration` 258 tests / 846 assertions (6 min 52 s), `CommandesClientFonctionnelTest` 8 tests / 35 assertions, lints OK, schéma in sync, PHPStan OK, php-cs-fixer 0 fichier, `doctrine:fixtures:load` OK avec 3 messages en file. `tests/Functional` hors « mes commandes » non lancé (lot 13).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise ».

## Message de commit proposé

```
feat: email d'expédition, suivi dans « mes commandes » et démo expédiée via AdminOrderTransitioner (étape 11, lot 4)
```
