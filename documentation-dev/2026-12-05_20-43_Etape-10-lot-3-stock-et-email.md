# Étape 10 — lot 3 : `completed.pay`, décrémentation du stock et email de confirmation

- **Date** : 2026-12-05 20:43
- **Branche** : feature/10-paiement-factice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, point de reprise |
| dev-symfony | sonnet | lot 3 : `OrderPaidSubscriber`, `OrderConfirmationMailer`, gabarits HTML / texte, paramètre expéditeur — OK |
| verificateur | haiku | lot 3 : **OK** |

**Échecs et reprises** : aucun. Le code du lot a été commité par l'humain avant la rédaction de cette fiche (`d3cd503`).

## Fichier(s) modifié(s)

- `src/EventSubscriber/OrderPaidSubscriber.php` — créé
- `src/Mailer/OrderConfirmationMailer.php` — créé
- `templates/emails/order_confirmation.html.twig` — créé
- `templates/emails/order_confirmation.txt.twig` — créé
- `config/services.yaml` — modifié
- `.env` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-05_20-43_Etape-10-lot-3-stock-et-email.md` — créé

## Résumé des changements

- `OrderPaidSubscriber` sur `workflow.order_process.completed.pay` : `withdrawStock` (priorité 10, `StockKeeper::withdraw()`) puis `sendConfirmation` (priorité 0) ; aucune exception rattrapée (une erreur annule la transaction de `pay`).
- `OrderConfirmationMailer` : `TemplatedEmail` (HTML + texte, `locale('fr')`, expéditeur `app.mailer.sender`, sujet « Confirmation de votre commande X ») ; `context()` public, scalaires et tableaux seulement, lus dans les snapshots (`OrderItem`, adresses figées), pays en clair, URL absolue de la commande ; `\LogicException` si l'email du client est `null`.
- Gabarits : montants par `money`, aucun `|raw`, mention « Paiement simulé … aucun débit réel », lien vers la commande.
- `.env` : `MAILER_SENDER="Instruments de musique <boutique@example.test>"` ; `DEFAULT_URI` passé de `http://localhost` à `http://localhost:8000`.
- Messenger inchangé : `SendEmailMessage` déjà routé vers `async` (Doctrine), y compris en test (pas d'`in-memory`, ADR 0004 §5) ; la ligne `messenger_messages` est insérée dans la transaction de `pay` (outbox transactionnel).
- Limites : pas d'email dans Mailpit tant que le worker (lot 5) n'existe pas ; en test, `assertEmailCount` ne voit pas ces emails (compter dans `messenger_messages`) ; le rendu réel des gabarits reste à tester (lot 7).

## Raison

Plan `docs/architecture/plans/etape-10-paiement.md` lot 3, CLAUDE.md §4.4 (stock et email déclenchés par `completed.pay`) et ADR 0004 §5.

## Vérification

`verificateur` : **OK** — PHPStan sans erreur, php-cs-fixer 0 fichier, `lint:container` / `lint:twig` / `lint:yaml` OK, mapping Doctrine OK, PHPUnit 378 tests / 4017 assertions sans erreur ; aucun `|raw`, aucune entité dans le contexte de l'email, aucun `getProduct()` dans le mailer.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise ».

## Message de commit proposé

```
docs(dev): fiche du lot 3 de l'étape 10 (stock et email au paiement)
```
