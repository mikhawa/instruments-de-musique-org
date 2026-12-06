# 0005 — Back-office EasyAdmin : accès, écritures protégées, stock, prix, suppressions

- **Date :** 2026-12-06
- **Statut :** proposé. Les points 1 à 9 et 12, ainsi que le service `AdminRoleManager` et la commande console du point 10, sont tranchés. Restent en attente des réponses de l'humain (questions en fin de document) : les actions sur les comptes dans l'interface (points 10 et 11), le remboursement et la suppression des produits vendus.
- **Plan d'implémentation :** [`docs/architecture/plans/etape-11-back-office.md`](../plans/etape-11-back-office.md)
- **Complète :** ADR 0001 (slugs, suppressions RESTRICT), ADR 0003 (annulation par un administrateur), ADR 0004 (stock verrouillé au paiement)

## Contexte

Étape 11 de `PLAN.md` : aucun back-office n'existe (`src/Controller/Admin` absent ; `config/routes/easyadmin.yaml` charge déjà le type `easyadmin.routes`). La version installée est **EasyAdmin 5.10.4**, qui n'a plus que des URL lisibles (*pretty URLs*), avec des routes générées par `#[AdminDashboard]` et `#[AdminRoute]`.

Plusieurs écritures sont aujourd'hui protégées par des services. Un CRUD généré les contournerait :

- **Statut et champs de paiement d'`Order`** : seuls `OrderWorkflow`, `OrderPaymentRecorder` et `PaymentResultHandler` peuvent les modifier (ADR 0003 §2, ADR 0004). C'est le point **I4** de l'audit de l'étape 10.
- **Stock** : le paiement pose un `SELECT … FOR UPDATE` sur les produits, puis un `UPDATE … WHERE stock >= q` (ADR 0004). Un formulaire d'édition lit le stock à l'affichage puis réécrit une valeur absolue au `flush()`. Si une vente a lieu entre les deux, elle est écrasée : c'est une **mise à jour perdue**, qui peut mener à une survente. C'est le point **I6**.
- **Montants** : `MoneyType` (et donc `MoneyField`) convertit la saisie en passant par un `float` (`MoneyToLocalizedStringTransformer::reverseTransform()`, multiplication par le diviseur). CLAUDE.md §4.2 interdit tout `float` pour un prix.
- **Suppressions RESTRICT** (ADR 0001 §6) : EasyAdmin transforme l'exception de clé étrangère en `EntityRemoveException`, ce qui donne une page d'erreur **409**. De plus, Doctrine ORM 3 ferme l'EntityManager quand le `flush()` échoue.
- **Actions POST personnalisées** : `Action::renderAsForm()` produit un `<form method="post">` **sans jeton CSRF** (gabarit `@EasyAdmin/crud/action.html.twig`). Seules les actions natives `delete`, `batchDelete` et la bascule booléenne vérifient un jeton.
- **Comptes** : jamais supprimés, seulement anonymisés (ADR 0003 §12). Le mot de passe ne doit jamais être exposé. Enfin, il n'y a pas de fixtures en préproduction : il faut un autre moyen de créer le premier administrateur.

## Décision

1. **Accès.**
   - Un seul tableau de bord : `App\Controller\Admin\DashboardController`, avec `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`.
   - `#[IsGranted('ROLE_ADMIN')]` sur le tableau de bord **et** sur chaque contrôleur CRUD : c'est une défense en profondeur, en plus de la règle `access_control` `^/admin` qui existe déjà.
   - Un `ROLE_USER` reçoit une **403**, un anonyme est redirigé vers `/connexion`. Le refus en 404 (ADR 0003 §9) ne vise que les ressources d'un autre client ; il ne s'applique pas ici.

2. **Slugs-clés primaires.**
   - À la création : `SlugField` (cible `name`), via `onlyWhenCreating()`.
   - Ensuite, le slug est **absent** des formulaires d'édition et n'est affiché qu'en index et en détail. Un champ `slug` forgé dans un POST d'édition est rejeté par le composant Form, qui refuse les champs en trop.
   - Le setter à usage unique (`LogicException`) reste le dernier filet.

3. **Commandes en lecture seule ; transitions par actions dédiées.**
   - CRUD `Order` : index et détail seulement. Les actions `NEW`, `EDIT`, `DELETE` et `BATCH_DELETE` sont désactivées. Aucun champ de formulaire ne porte sur `status`, `payment*`, `paidAt`, les totaux ou les adresses.
   - Le détail affiche les lignes snapshot (`OrderItem`), les adresses figées, la ventilation de la TVA et les traces du paiement.
   - Transitions disponibles depuis l'admin :
     - `ship` (`paid` → `shipped`) ;
     - `cancel` (`pending_payment` → `cancelled`), qui répond à l'ADR 0003 §9 bis ;
     - `refund` : seulement si l'humain l'accepte (question 1).
   - Ces transitions sont des actions personnalisées en **POST uniquement**, déclarées par `#[AdminRoute(path: '/{entityId}/…', options: ['methods' => ['POST']])]`.
   - Chacune est protégée par un jeton CSRF propre à la commande et à la transition (`admin-commande-<transition>-<uuid>`). Ce jeton est rendu par un gabarit d'action dédié et vérifié par `CsrfProtectedTrait::denyUnlessCsrfValid()`, qui renvoie une vraie 403.
   - Le traitement passe par `App\Admin\AdminOrderTransitioner`, qui :
     - n'accepte que les transitions d'une liste blanche (`checkout` et `pay` n'y figurent **jamais**) ;
     - ouvre une transaction et relit la commande sous `PESSIMISTIC_WRITE` ;
     - vérifie la transition avec `can()`, puis l'applique avec `OrderWorkflow::apply()` ;
     - renvoie une `enum AdminTransitionResult`, sans exception pour les cas attendus.
   - *Écarté — afficher `status` en `ChoiceField` modifiable* : contournerait le workflow et ses écouteurs (numéro, stock, email).
   - *Écarté — action EasyAdmin en GET (`linkToCrudAction`)* : une modification d'état par GET peut être déclenchée par un préchargement ou une balise `<img>`.
   - *Écarté — `renderAsForm()` sans jeton* : la `SameSite=Lax` du cookie de session ne protège pas d'un formulaire soumis depuis un sous-domaine, et le projet impose un CSRF explicite sur tout POST protégé.

4. **Garde `ship` sur adresses anonymisées.** `OrderWorkflowGuardSubscriber` bloque désormais aussi `ship` quand `addressesAnonymizedAt` est renseigné : on n'expédie pas vers une adresse effacée. Le cas ne survient qu'après le délai légal ; la garde garantit qu'il reste sans effet.

5. **Stock : jamais réécrit par un formulaire d'édition.**
   - `stock` n'est saisi qu'**à la création** du produit : le produit n'existe pas encore, donc aucune concurrence n'est possible. Ensuite, il n'est qu'affiché.
   - Comme Doctrine n'écrit que les colonnes modifiées, l'édition éditoriale d'un produit ne touche jamais `stock`.
   - Pour modifier le stock, une action « Ajuster le stock » (GET formulaire, POST) appelle `App\Inventory\StockAdjuster::adjust(slug, stock attendu, nouveau stock)`. Le service procède par **comparer-puis-écrire sous verrou** :
     1. il ouvre une transaction ;
     2. il appelle `ProductRepository::lockStockLevels([slug])` (`FOR UPDATE`, la même requête que le paiement) ;
     3. il compare le stock courant à la valeur affichée à l'administrateur. S'ils diffèrent, le résultat est `StockChanged`, avec la valeur courante, et rien n'est écrit ;
     4. sinon, il exécute `UPDATE product SET stock = :nouveau WHERE slug = :s`.
   - Le résultat est une `enum`, sans exception.
   - Un ajustement concurrent d'un paiement attend la fin de la transaction du paiement, puis constate le changement.
   - *Écarté — champ `stock` libre à l'édition* : c'est la mise à jour perdue décrite en I6.
   - *Écarté — ajustement par différence (« +3 »)* : il évite la mise à jour perdue pour une réception, mais pas pour un inventaire physique (« il en reste 4 »). Il impose aussi de séparer les cas `+` et `-`, car l'arithmétique sur une colonne `INT UNSIGNED` lève une erreur dès qu'un résultat intermédiaire est négatif.
   - *Écarté — verrou optimiste `#[ORM\Version]` sur `Product`* : migration nécessaire, et les `UPDATE` DBAL du paiement ne l'incrémentent pas. Toute modification éditoriale concurrente d'un paiement échouerait.

6. **Prix sans `float`.**
   - Un type de formulaire `App\Form\Type\EuroCentsType` (un `TextType` avec un `DataTransformer`) convertit la chaîne « 19,99 » en `1999` (`int`) par traitement de chaîne : expression régulière `^\d{1,7}(?:[.,]\d{1,2})?$`, puis concaténation des parties entière et décimale.
   - Le sens inverse donne `1999` → « 19,99 ».
   - Les montants sont affichés par `MoneyExtension::format()`, le filtre `money`.
   - *Écarté — `MoneyField` / `MoneyType` avec `divisor: 100`* : passage par un `float`.
   - *Écarté — `IntegerField` en centimes* : source d'erreurs de saisie (facteur 100).

7. **Suppressions.**
   - `BATCH_DELETE` est désactivée sur **tous** les CRUD.
   - `DELETE` est désactivée pour `Order` et `User` ; `OrderItem` n'a pas de CRUD.
   - Pour les autres entités, un écouteur de `BeforeEntityDeletedEvent` interroge `App\Admin\DeletionGuard::blockersFor(object)`, qui renvoie une `list<string>` de messages lisibles :
     - famille : rattachée à des instruments, des menus ou des entrées de menu ;
     - instrument : visé par des entrées de menu ;
     - produit : selon la question 3.
   - Si la liste n'est pas vide, l'écouteur ajoute un message flash d'erreur (« dépubliez plutôt »), puis arrête l'événement en renvoyant une redirection 303 vers le détail. Rien n'atteint la base, et l'EntityManager reste ouvert.
   - La page 409 d'EasyAdmin ne reste qu'un filet, pour le cas d'une concurrence entre le contrôle et la suppression.

8. **Entités sans CRUD.**
   - `OrderItem` et `OrderShippingVatShare` : affichés dans le détail de la commande seulement.
   - `Address` : par minimisation RGPD, l'administrateur voit les adresses figées des commandes, pas le carnet.
   - `OrderSequence` : technique.
   - `ShippingZone` / `ShippingRate` / `ShippingZoneCountry` : selon la question 5.

9. **Textes riches.**
   - Saisie par `TextEditorField` (Trix).
   - Les **pièces jointes Trix sont désactivées** : une entrée AssetMapper `admin` annule `trix-file-accept` et masque le bouton. Aucun point d'upload n'existe, et une image collée produirait une URL `blob:` inutilisable.
   - Côté site public, l'affichage reste `|sanitize_html('app.rich_text')`, déjà en place.
   - Dans le détail de l'admin, un gabarit de champ dédié affiche le même rendu nettoyé, au lieu du texte échappé par défaut d'EasyAdmin (`nl2br`). Aucun `|raw`.

10. **Rôles** (UI sous réserve de la question 2). Un service `App\Security\AdminRoleManager` porte les règles. Il ne gère **que** `ROLE_ADMIN` : aucune saisie libre de rôles, et `ROLE_USER` reste implicite.
    - `grant()` : refusé pour un compte anonymisé ; idempotent.
    - `revoke()` :
      - refusé sur soi-même ;
      - refusé si cela ne laisserait **aucun** administrateur actif. Le comptage se fait dans une transaction, avec `SELECT … FOR UPDATE` sur les comptes administrateurs : deux révocations croisées sont ainsi sérialisées.
    - Le résultat est une `enum`, sans exception.
    - Un administrateur rétrogradé perd l'accès dès sa requête suivante : Symfony compare les rôles au rafraîchissement du jeton.
    - **Commande console `app:utilisateur:role-admin <email> [--retirer]`** : elle passe par le même service. C'est le seul moyen de créer le premier administrateur en préproduction, puisqu'il n'y a pas de fixtures.

11. **Comptes** (sous réserve des questions 2 et 4).
    - CRUD `User` en index et détail seulement : email, nom, rôles, dates, anonymisation, lien vers ses commandes. `NEW`, `EDIT` et `DELETE` sont désactivées.
    - Le mot de passe (haché) n'est jamais un champ, même en lecture.
    - Actions POST + CSRF : « Promouvoir administrateur » et « Retirer le rôle administrateur » (point 10), et éventuellement « Anonymiser le compte ». Cette dernière passe par `AccountAnonymizer` ; elle est refusée sur soi-même, sur un `ROLE_ADMIN` (il faut le rétrograder d'abord, comme pour `/compte/supprimer`) et sur un compte déjà anonymisé.

12. **Aucune migration** à l'étape 11.

## Conséquences

- Points I4 et I6 de l'audit de l'étape 10 traités : aucune écriture admin de `status`, des champs de paiement ou du stock ne contourne les services.
- Les tests d'architecture sont étendus :
  - l'admin n'utilise jamais `OrderTransition::Pay` ni `OrderTransition::Checkout` ;
  - `->setStockLevel(` n'est appelé que par `StockAdjuster` ;
  - aucun `MoneyField` ni `MoneyType` dans `src/`.
- Dans les tests, les URL de l'admin dépendent du générateur de routes d'EasyAdmin : il faut les obtenir par le routeur (`admin_<crud>_<action>`), jamais par des chemins écrits en dur.
- Les modifications de contenu ne sont pas historisées (pas de journal d'audit en base). Les transitions sont tracées par l'`audit_trail` du workflow, et les ajustements de stock et changements de rôle par un journal `info` (UUID de l'administrateur, identifiant de la cible, anciennes et nouvelles valeurs, sans données personnelles). Un journal d'audit en base reste à envisager avant une exploitation réelle.
- L'ajustement de stock n'est pas un registre de mouvements (réceptions, casse, inventaire) : hors périmètre.

## Questions pour l'humain (recommandations)

1. **Remboursement (`refund`) depuis l'admin à l'étape 11 ?** Recommandation : **non**. `PaymentGatewayInterface` n'a pas de `refund()` ; avec la passerelle factice, l'action ne ferait que changer le statut, et la restitution de stock n'est pas tranchée (ADR 0004). À traiter avec Stripe. Si la réponse est oui : action « Marquer remboursée » réservée à la passerelle `fake`, sans restitution de stock, avec confirmation.
2. **Gestion de `ROLE_ADMIN` dans l'admin** (promouvoir ou rétrograder un compte) ? Recommandation : **oui**, avec les règles du point 10. La commande console est créée dans tous les cas.
3. **Suppression d'un produit déjà commandé** ? Aujourd'hui, `OrderItem → Product` est en `SET NULL` ; une commande `pending_payment` qui le contient serait annulée au paiement. Recommandation : **refuser la suppression** d'un produit référencé par au moins une ligne de commande (on le dépublie) ; la suppression reste possible pour un produit jamais vendu.
4. **Anonymisation d'un compte client par un administrateur** (demande RGPD reçue hors du site) ? Recommandation : **oui**, par `AccountAnonymizer`, avec confirmation, refusée aux comptes administrateurs et à soi-même.
5. **CRUD des zones et tarifs de livraison** (`ShippingZone`, `ShippingRate`, pays) à l'étape 11 ? Recommandation : **non**, dans une étape 11 bis. Ce CRUD imbrique des collections (pays à clé primaire ISO, tranches validées par `validateRates`), et le contrôle du TTC affiché protège déjà les commandes contre un changement de tarif en cours de checkout.
6. **Expédition : numéro de suivi ou email au client ?** Recommandation : **non** à l'étape 11 (pas de colonne, pas d'email). À reprendre avec un vrai transporteur.
7. **Modification du nom ou de l'email d'un client par l'admin ?** Recommandation : **non** (lecture seule). La modification d'email dépend de la vérification d'email, qui reste un point ouvert.
