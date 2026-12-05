# 0003 — Commande : workflow `order_process`, passage de commande, stock, RGPD

- **Date :** 2026-12-05
- **Statut :** accepté — complète l'[ADR 0002](0002-adresses-tva-port-numerotation-rgpd.md) ; **§6 modifié par l'[ADR 0004](0004-paiement-factice-stock-email.md)** : une rupture au paiement annule la commande d'office, au lieu de la laisser en `pending_payment`
- **Plan d'implémentation :** [`docs/architecture/plans/etape-09-commande.md`](../plans/etape-09-commande.md)

## Contexte

Étape 9 de `PLAN.md`. Le modèle est en place (ADR 0001 et 0002) : `Order` (statut `OrderStatus`, `setStatus()` `@internal`), `OrderItem` immuable, `AddressSnapshot`, `OrderShippingVatShare`, `OrderReferenceGenerator`, `ShippingCostCalculator`, `Vat`, panier en session (`CartService`, `CartLine`). Il manque le workflow (`workflows: null`), le passage de commande, l'accès aux commandes et le volet RGPD (anonymisation de compte, purge des adresses).

Décisions de l'humain du 2026-12-05 :

- `cancelled` n'est atteignable **qu'avant paiement** (depuis `cart` ou `pending_payment`) ; `refunded` depuis `paid` ou `shipped`. Une commande payée ne s'annule pas, elle se rembourse. Cela confirme l'hypothèse de l'ADR 0002.
- Périmètre : cœur de la commande + RGPD (`AccountAnonymizer`, `AddressVoter`, commande `app:rgpd:anonymiser-adresses-commandes`).
- La décrémentation du stock et l'email de confirmation restent à l'étape 10 (`workflow.order_process.completed.pay`).

Vérifié dans `vendor/` (Symfony 7.4) : `MethodMarkingStore` gère les `BackedEnum` (`setStatus(OrderStatus $status, array $context)`), et la configuration des workflows accepte `places: 'FQCN::*'` et `!php/enum` dans `initial_marking`, `from` et `to`.

## Décision

1. **Workflow** : `state_machine` `order_process`, `marking_store: method` sur `status`, places = cas de `OrderStatus`, `initial_marking` = `cart`. Cinq transitions :

   | Transition | De | Vers |
   |---|---|---|
   | `checkout` | `cart` | `pending_payment` |
   | `pay` | `pending_payment` | `paid` |
   | `ship` | `paid` | `shipped` |
   | `cancel` | `cart`, `pending_payment` | `cancelled` |
   | `refund` | `paid`, `shipped` | `refunded` |

   - `cancelled`, `refunded` sont terminales ; `shipped` ne mène qu'à `refunded`.
   - Les noms de transition sont portés par une `enum OrderTransition: string` (aucune chaîne magique dans le code).
   - Gardes (écouteur `guard`) : `checkout` est bloqué si `!Order::isReadyForCheckout()`, et `pay` si les adresses ont été anonymisées (point 12). Pas de garde en *expression language* (non typée, invisible pour PHPStan).
   - `audit_trail` activé (journalisation des transitions).
   - *Écarté — `type: workflow`* : une commande n'a qu'un état à la fois.
   - *Écarté — `cancel` depuis `paid`* : refusé par l'humain ; un remboursement est un événement comptable distinct.

2. **Toute transition s'applique dans une transaction qui contient aussi le `flush()`.** Un service `App\Order\OrderWorkflow` encapsule le workflow : `apply()` lève une `\LogicException` hors transaction, `transition()` ouvre la transaction (`wrapInTransaction`) et applique. Ainsi, tout effet de bord écrit en base par un écouteur (numéro de commande aujourd'hui, stock et file d'emails à l'étape 10) est validé ou annulé avec le changement d'état. Personne n'appelle `WorkflowInterface::apply()` directement, et jamais `setStatus()`.

3. **Une commande n'est jamais persistée au statut `cart`.** Le panier reste en session (`[slug => quantité]`). Au moment de confirmer, le service construit en mémoire une `Order` au statut `cart` (lignes puis port), la persiste et applique `checkout` dans la même transaction. `cart` reste une place du workflow (état initial, transitoire), et `cancel` depuis `cart` est conservé pour la complétude et l'anonymisation.
   - *Écarté — persister un panier `cart` en base* : doublon avec la session, commandes fantômes à purger, et `Order` exige déjà ses adresses au constructeur.

4. **Construction partagée aperçu / confirmation.** `App\Order\OrderBuilder` fabrique l'`Order` non persistée depuis `CartService::getLines()`, les deux `Address` choisies (copiées en `AddressSnapshot`) et `ShippingCostCalculator`. Le récapitulatif affiche cette commande en mémoire. La confirmation la reconstruit à l'identique : un seul code de calcul, donc l'aperçu et la commande ne peuvent pas diverger.

5. **Prix affiché = prix commandé.** Le formulaire de confirmation renvoie le TTC affiché (`expectedTotalInclVatInCents`). Si le total recalculé diffère (prix, taux, port ou stock modifiés entre-temps), aucune commande n'est créée : retour au récapitulatif avec un message.

6. **Stock à la création : contrôle sans réservation ni verrou.**
   - Juste avant la transaction, `CartService::getLines()` recharge les produits. Produit dépublié ou épuisé, ou quantité supérieure au stock : le panier est ajusté et le checkout s'arrête (retour au panier avec les messages). Aucun numéro n'est consommé.
   - Le stock n'est **pas** réservé à la création, conformément à CLAUDE.md §4.4 (décrémentation à `completed.pay`). Deux commandes `pending_payment` peuvent donc viser le même dernier exemplaire.
   - La garantie forte est apportée à l'étape 10 : dans la transaction de `pay`, `UPDATE product SET stock = stock - :q WHERE slug = :s AND stock >= :q` pour chaque ligne. 0 ligne modifiée = rupture, exception, rollback complet : la commande reste `pending_payment`.
   - *Écarté — `SELECT … FOR UPDATE` sur les produits au checkout* : sans réservation, le verrou serait relâché au commit et ne garantirait rien pour le paiement. Il sérialiserait les checkouts pour rien.
   - *Écarté par l'humain (2026-12-05) — réservation de stock au checkout* (décrément à `checkout`, restitution à `cancel`, expiration des commandes impayées) : le stock est contrôlé **au paiement**. Si deux clients visent le dernier exemplaire, le second est refusé au paiement avec un message (étape 10).

7. **Double soumission.** Le panier est vidé après le commit. Une seconde soumission trouve donc un panier vide. Les requêtes concurrentes d'une même session sont sérialisées par le verrou de session PHP (gestionnaire natif par fichiers). Si un gestionnaire de session sans verrou est adopté plus tard (Redis…), il faudra un jeton d'idempotence.

8. **Adresses au checkout** : choisies dans le carnet `Address` (livraison obligatoire, facturation = livraison par défaut). Elles sont transmises par leur UUID et résolues **par requête restreinte au propriétaire** (`AddressRepository::findOneOwnedBy`). Une adresse étrangère ou inconnue donne une 404. La saisie d'une nouvelle adresse passe par le carnet (`/compte/adresses/nouvelle?retour=commande`, cible de retour prise dans une liste fermée : pas de redirection ouverte). Une adresse de livraison dans un pays hors zone est signalée et refusée (`UndeliverableCountryException`).

9. **Accès** : voters `OrderVoter` (`ORDER_VIEW` : propriétaire ou `ROLE_ADMIN` ; `ORDER_CANCEL` : propriétaire seulement) et `AddressVoter` (`ADDRESS_MANAGE` : propriétaire seulement). Un refus renvoie une **404** (`#[IsGranted(..., statusCode: 404)]`), jamais une 403 : on ne confirme pas l'existence d'un UUID. `access_control` couvre `^/commande` et `^/compte` (`ROLE_USER`).

9 bis. **Annulation par le client** (décision de l'humain, 2026-12-05) : bouton « Annuler la commande » sur une commande `pending_payment`, dans le détail et la liste « Mes commandes ».
    - Envoi : POST `/compte/commandes/{id}/annuler` avec un jeton CSRF propre à la commande. Accès par `ORDER_CANCEL` (404 sinon).
    - Traitement : service `CustomerOrderCanceller`, qui relit la commande sous `PESSIMISTIC_WRITE` dans une transaction, puis applique `cancel` via `OrderWorkflow` si la transition est encore possible.
    - Résultat : un `enum CancellationResult` (`Cancelled`, `AlreadyCancelled`, `NotCancellable`) plutôt qu'une exception, pour ne pas fermer l'EntityManager. Chaque cas donne un message flash.
    - Le voter ne regarde pas le statut : une commande payée donne un refus propre, pas une 404. Un double clic produit « déjà annulée ».
    - L'annulation par un administrateur passera par EasyAdmin (étape 11).

10. **Entrées HTTP** :
    - choix d'adresses en GET, avec `#[MapQueryString]` (DTO `readonly`) ;
    - confirmation en POST, avec `#[MapRequestPayload]` (DTO `readonly`) et `#[IsCsrfTokenValid]` (jeton de session dédié) ;
    - carnet d'adresses et suppression de compte par le composant Form, sur des DTO mutables, comme `RegistrationData` (le composant Form ne sait pas hydrater une `readonly class`).

11. **Numérotation** : `OrderReferenceSubscriber` écoute `workflow.order_process.enter.pending_payment` et appelle `OrderReferenceGenerator::next()`. La transaction est garantie par le point 2.

12. **RGPD** :
    - `App\Gdpr\AccountAnonymizer::anonymize(User)` agit dans une transaction. Il verrouille les commandes du client (`PESSIMISTIC_WRITE`, contre un paiement concurrent) puis :
      - commandes `cart` / `pending_payment` : `cancel` via `OrderWorkflow`, puis `anonymizeAddresses()` ;
      - commandes `cancelled` : `anonymizeAddresses()` ;
      - commandes `paid` / `shipped` / `refunded` : intactes ;
      - enfin `User::anonymize()`, avec l'email `anonyme-<32 hex de l'UUID>@anonyme.invalid` et le mot de passe `'!'.bin2hex(random_bytes(32))` ; le carnet est vidé par `orphanRemoval`.
    - Point d'entrée client `/compte/supprimer` : ressaisie du mot de passe (`UserPassword`), puis déconnexion. **Refusé pour un `ROLE_ADMIN`** (confirmé par l'humain le 2026-12-05) : on évite qu'un administrateur se ferme lui-même l'accès au back-office.
    - Commande `app:rgpd:anonymiser-adresses-commandes` (`--dry-run`, `--batch-size`), **deux délais**, traités dans cet ordre :
      1. **Commandes jamais payées** (décision de l'humain, 2026-12-05) : nouveau paramètre `app.gdpr.unpaid_order_retention_months` (défaut **12**).
         - Critère : statut `pending_payment` ou `cancelled`, et `created_at` < maintenant − N mois (Bruxelles).
         - Ce critère se déduit du modèle **sans changement de schéma** : `cancel` n'est possible qu'avant paiement, et `paid`, `shipped`, `refunded` impliquent un `pay`. Si cette règle changeait un jour, il faudrait une colonne `paid_at`.
         - Les commandes `pending_payment` concernées sont d'abord **annulées** via le workflow (sous verrou `PESSIMISTIC_WRITE`, un lot par transaction), puis anonymisées.
         - Une garde sur `pay` bloque toute commande dont les adresses sont anonymisées.
      2. **Délai légal, tous statuts** : date limite = 1er janvier (année courante à Bruxelles − `app.gdpr.order_retention_years`) 00:00 `Europe/Brussels`. Ne restent concernées, en pratique, que les commandes payées.
    - Les dates limites sont converties dans le fuseau par défaut de PHP (celui des colonnes `created_at`). Un délai inférieur à 1 est refusé.
    - Traitement par lots : on relit les 100 premières commandes `addresses_anonymized_at IS NULL AND created_at < :limite` (et critère de statut pour le délai court), `flush()`, `clear()`, jusqu'à épuisement. Les lignes traitées sortent d'elles-mêmes du critère. Pas de `toIterable()` combiné à `clear()`.
    - Planification (cron ou Scheduler) : hors étape 9.

13. **Aucune modification de schéma** à l'étape 9 : les colonnes, index (`idx_orders_addresses_anonymized`, `uniq_orders_reference`) et contraintes nécessaires existent déjà. `paymentReference` reste pour l'étape 10.

## Conséquences

- L'étape 10 se branche ainsi :
  - le paiement appelle `OrderWorkflow::transition($order, OrderTransition::Pay)` après avoir relu la commande avec `PESSIMISTIC_WRITE` ;
  - le subscriber `completed.pay` décrémente le stock par `UPDATE` conditionnel, dans la transaction, et envoie l'email par `MailerInterface`. `SendEmailMessage` est routé vers `async` (`doctrine://default`) : le message est inséré dans `messenger_messages` **dans la même transaction**, et un rollback annule aussi l'email ;
  - une rupture au paiement fait échouer `pay`. Doctrine ORM 3 ferme alors l'`EntityManager` (`wrapInTransaction`) : le contrôleur doit traiter l'exception sans réutiliser l'EM, ou contrôler le stock avant la transaction.
- Une passerelle réelle (Stripe) qui encaisse avant notre transaction pourra rencontrer une rupture après encaissement : il faudra alors rembourser (`refund`). C'est un risque accepté avec le contrôle au paiement ; il sera à traiter lors du passage à Stripe.
- Les checkouts d'une même année restent sérialisés sur la ligne `order_sequence` (ADR 0002).
- `cart` n'apparaît jamais en base : les listes « mes commandes » filtrent néanmoins `status <> cart` par sécurité.
- Les commandes impayées (`pending_payment`) ne sont pas expirées à court terme. Elles sont annulées par la purge RGPD au bout de `app.gdpr.unpaid_order_retention_months`.
- Un test d'architecture interdit tout appel à `->setStatus(` dans `src/` (seule `Order` le déclare).
- Aucun changement de schéma, y compris pour le délai court.
- Les délais de 12 mois et de 10 ans restent à faire valider par un juriste ou un comptable.
- Questions de l'étape 9 tranchées par l'humain le 2026-12-05 :
  - stock contrôlé au paiement, sans réservation ;
  - annulation par le client : oui ;
  - délai court pour les commandes jamais payées ;
  - suppression de compte refusée aux administrateurs.
