# 0005 — Back-office EasyAdmin : accès, écritures protégées, stock, prix, suppressions, livraison, expédition suivie

- **Date :** 2026-12-06
- **Statut :** accepté. Les réponses de l'humain du 2026-12-06 sont intégrées ; elles figurent en fin de document. Une question secondaire reste ouverte (liste des transporteurs, voir la fin du document) ; elle ne bloque pas l'étape.
- **Plan d'implémentation :** [`docs/architecture/plans/etape-11-back-office.md`](../plans/etape-11-back-office.md)
- **Complète :**
  - ADR 0001 : slugs, suppressions RESTRICT ;
  - ADR 0002 : zones et tarifs de port ;
  - ADR 0003 : annulation par un administrateur, RGPD ;
  - ADR 0004 : stock verrouillé au paiement ; modèle « contexte obligatoire + écouteur `transition.*` + email `async` ».

## Contexte

Étape 11 de `PLAN.md` : aucun back-office n'existe. `src/Controller/Admin` est absent, et `config/routes/easyadmin.yaml` charge déjà le type `easyadmin.routes`. La version installée est **EasyAdmin 5.10.4**, qui n'accepte plus que des URL lisibles, avec des routes déclarées par `#[AdminDashboard]` et `#[AdminRoute]`.

Plusieurs écritures sont aujourd'hui protégées par des services. Un CRUD généré les contournerait :

- **Statut et champs de paiement d'`Order`** : seuls `OrderWorkflow`, `OrderPaymentRecorder` et `PaymentResultHandler` les modifient (ADR 0003 §2, ADR 0004). C'est le point **I4** de l'audit de l'étape 10.
- **Stock** : le paiement pose un `SELECT … FOR UPDATE`, puis un `UPDATE … WHERE stock >= q` (ADR 0004). Un formulaire d'édition lit le stock à l'affichage et réécrit une valeur absolue au `flush()`. Si une vente a lieu entre les deux, elle est perdue, et une survente devient possible. C'est le point **I6**.
- **Montants** : `MoneyType` (et donc `MoneyField`) convertit la saisie en passant par un `float` (`MoneyToLocalizedStringTransformer::reverseTransform()`). CLAUDE.md §4.2 l'interdit.
- **Suppressions RESTRICT** (ADR 0001 §6) : EasyAdmin transforme l'exception de clé étrangère en `EntityRemoveException`, qui donne une page **409**. Doctrine ORM 3 ferme de plus l'EntityManager quand le `flush()` échoue.
- **Actions POST personnalisées** : `Action::renderAsForm()` rend un `<form method="post">` **sans jeton CSRF**.
- **Comptes** : jamais supprimés, seulement anonymisés (ADR 0003 §12). Le mot de passe n'est jamais exposé. Il n'y a pas de fixtures en préproduction : il faut donc un autre moyen de créer le premier administrateur.
- **Zones de livraison** (ADR 0002) :
  - la clé primaire de `ShippingZoneCountry` est le code pays ISO `CHAR(2)` : Doctrine ne sait pas modifier une clé primaire ;
  - pour un même `flush()`, Doctrine exécute les insertions **avant** les suppressions : retirer puis rajouter un même pays en une seule soumission viole la clé primaire ;
  - la règle « un tarif au seuil 0, seuils uniques » (`ShippingZone::validateRates`) ne se vérifie qu'au niveau de la zone ;
  - `Order` ne référence pas les zones : le port est figé en montants dans la commande.
- **Expédition** : `ship` ne porte aujourd'hui aucune information et n'envoie rien. L'humain demande un numéro de suivi et un email au client.

## Décision

1. **Accès.**
   - Tableau de bord `App\Controller\Admin\DashboardController`, avec `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`.
   - `#[IsGranted('ROLE_ADMIN')]` sur le tableau de bord **et** sur chaque contrôleur CRUD : c'est une défense en profondeur, qui s'ajoute à la règle `access_control` `^/admin`.
   - Un `ROLE_USER` reçoit une **403**, un anonyme est redirigé vers `/connexion`. Le refus en 404 (ADR 0003 §9) ne vise que les ressources d'un autre client ; il ne s'applique pas ici.
   - Les chemins sont en français, déclarés par un `#[AdminRoute]` de classe.

2. **Clés primaires naturelles** (slugs, code pays).
   - Saisie à la création seulement : `SlugField` (`onlyWhenCreating()`) pour les slugs, `CountryField` pour le pays.
   - Elles sont **absentes** des formulaires d'édition. Un champ forgé est **ignoré** : le `CrudFormType` d'EasyAdmin 5.10.4 active `allow_extra_fields`, le formulaire reste valide mais la valeur n'est jamais écrite (constaté au lot 5 : slug inchangé en base).
   - Le setter à usage unique (`LogicException`) reste le dernier filet pour les slugs.

3. **Commandes en lecture seule ; transitions par actions dédiées.**
   - CRUD `Order` : index et détail seulement (`NEW`, `EDIT`, `DELETE` et `BATCH_DELETE` désactivées). Aucun champ de formulaire ne porte sur le statut, le paiement, l'expédition, les totaux ou les adresses.
   - Transitions disponibles depuis l'admin : **`ship`** et **`cancel`** seulement. `refund` est écarté par l'humain jusqu'à Stripe. `pay` et `checkout` ne sont jamais proposés.
   - **Annuler** : action en POST + CSRF. Le jeton, `admin-commande-annuler-<uuid>`, est rendu par un gabarit d'action dédié et vérifié par `CsrfProtectedTrait::denyUnlessCsrfValid()` (vraie 403).
   - **Expédier** : page de formulaire (GET), puis POST validé par le composant Form, avec un jeton de session `admin-expedition-<uuid>` (point 14).
   - Les deux passent par `App\Admin\AdminOrderTransitioner`, avec les méthodes `ship(Order, ShipmentDetails, User)` et `cancel(Order, User)`. Le service :
     - ouvre une transaction et relit la commande sous `PESSIMISTIC_WRITE` ;
     - vérifie la transition avec `can()`, puis l'applique avec `OrderWorkflow::apply()` ;
     - renvoie une `enum AdminTransitionResult`, sans exception pour les cas attendus.
   - *Écarté — `status` en `ChoiceField` modifiable* : contournerait le workflow et ses écouteurs.
   - *Écarté — action en GET* : un préchargement suffirait à modifier l'état.
   - *Écarté — `renderAsForm()` sans jeton* : aucune protection CSRF.

4. **Garde `ship`.** `OrderWorkflowGuardSubscriber` bloque aussi `ship` quand les adresses sont anonymisées : on n'expédie pas vers une adresse effacée.

5. **Stock : jamais réécrit par un formulaire d'édition.**
   - `stock` n'est saisi qu'**à la création** du produit, puis seulement affiché. Comme Doctrine n'écrit que les colonnes modifiées, l'édition éditoriale d'un produit ne touche pas le stock.
   - Pour modifier le stock, l'action « Ajuster le stock » appelle `App\Inventory\StockAdjuster::adjust(slug, stock attendu, nouveau stock)`, qui procède par **comparer-puis-écrire sous verrou** :
     1. dans une transaction, `ProductRepository::lockStockLevels()` pose le `FOR UPDATE` (la même requête que le paiement) ;
     2. si le stock courant diffère de la valeur affichée, le résultat est `StockChanged` et rien n'est écrit ;
     3. sinon, `UPDATE product SET stock = :nouveau`.
   - Le résultat est une `enum`.
   - *Écarté — champ `stock` libre* : c'est la mise à jour perdue décrite en I6.
   - *Écarté — ajustement par différence* : ne couvre pas l'inventaire physique, et l'arithmétique sur `INT UNSIGNED` est piégeuse.
   - *Écarté — `#[ORM\Version]`* : migration nécessaire, et les `UPDATE` DBAL du paiement ne l'incrémentent pas.

6. **Montants sans `float`.**
   - `App\Form\Type\EuroCentsType` (un `TextType` avec un `DataTransformer`) convertit « 19,99 » en `1999` par traitement de chaîne : expression régulière `^\d{1,7}(?:[.,]\d{1,2})?$`, puis concaténation des parties entière et décimale. Le sens inverse donne « 19,99 ».
   - Ce type sert pour les prix des produits, les prix des tarifs de port et leurs seuils.
   - Les montants sont affichés par le filtre `money`.
   - *Écarté — `MoneyField` / `MoneyType`* : passage par un `float`.
   - *Écarté — saisie en centimes* : source d'erreurs de saisie (facteur 100).

7. **Suppressions.**
   - `BATCH_DELETE` est désactivée partout.
   - `DELETE` est désactivée pour `Order` et `User` ; `OrderItem` n'a pas de CRUD.
   - Un écouteur de `BeforeEntityDeletedEvent` interroge `App\Admin\DeletionGuard::blockersFor(object): list<string>`. Les blocages :
     - famille rattachée à des instruments, des menus ou des entrées de menu ;
     - instrument visé par des entrées de menu ;
     - **produit référencé par au moins une ligne de commande** (décision de l'humain : on le dépublie ; un produit jamais commandé peut être supprimé) ;
     - **zone qui contient encore des pays** (il faut d'abord les déplacer ou les retirer).
   - S'il y a un blocage, l'écouteur ajoute un message flash, puis renvoie une redirection 303 vers le détail. Rien n'atteint la base.
   - La page 409 d'EasyAdmin ne reste qu'un filet, pour une concurrence entre le contrôle et la suppression.

8. **Entités sans CRUD.**
   - `OrderItem` et `OrderShippingVatShare` : affichés dans le détail de la commande.
   - `Address` : minimisation RGPD.
   - `OrderSequence` : technique.

9. **Textes riches.**
   - Saisie par `TextEditorField` (Trix), **sans pièces jointes** : une entrée AssetMapper `admin` annule `trix-file-accept`.
   - Affichage nettoyé par `|sanitize_html('app.rich_text')`, sur le site public comme dans le détail de l'admin (gabarit de champ dédié). Aucun `|raw`.

10. **Rôles** (accepté par l'humain).
    - `App\Security\AdminRoleManager` ne gère **que** `ROLE_ADMIN` :
      - `grant()` est refusé pour un compte anonymisé ;
      - `revoke()` est refusé sur soi-même, et refusé s'il ne resterait aucun administrateur actif. Le comptage se fait sous `FOR UPDATE` sur les comptes administrateurs : deux révocations croisées sont sérialisées.
    - Actions POST + CSRF « Promouvoir administrateur » et « Retirer le rôle administrateur ».
    - La commande console `app:utilisateur:role-admin <email> [--retirer]` passe par le même service. C'est elle qui crée le premier administrateur en préproduction.

11. **Comptes.**
    - CRUD `User` en lecture seule : `NEW`, `EDIT` et `DELETE` désactivées. Le nom et l'email ne sont pas modifiables (décision de l'humain). Le mot de passe n'est jamais affiché.
    - Action POST + CSRF « Anonymiser le compte » (acceptée par l'humain) :
      - elle passe par `AccountAnonymizer`, avec confirmation ;
      - elle est refusée pour un `ROLE_ADMIN` (il faut le rétrograder d'abord), pour soi-même et pour un compte déjà anonymisé ;
      - le contrôleur revérifie ces conditions, sans s'en remettre au seul affichage du bouton.

12. **Une migration** : colonnes d'expédition et `CHECK` sur `orders` (point 14). Rien d'autre ne change dans le schéma.

13. **CRUD des zones, pays et tarifs de livraison** (demandé par l'humain à l'étape 11).
    - **`ShippingZone`** : `name` et `position`. Les **tarifs** sont édités dans le formulaire de la zone, par un `CollectionField` dont chaque entrée est un `App\Form\Admin\ShippingRateFormType` (seuil et prix en `EuroCentsType`). Ainsi, `Assert\Valid` et `validateRates()` (seuil 0 obligatoire, seuils uniques, au moins un tarif) s'appliquent au moment de l'enregistrement. Les tarifs ont un identifiant entier : leur modification ne pose pas de problème de clé primaire.
    - **`ShippingZoneCountry`** : un **CRUD séparé**, une ligne par pays.
      - Le code pays (`CountryField`, ISO alpha-2, affiché en français) n'est saisi qu'à la création, puis il est absent de l'édition.
      - La **zone est modifiable** : déplacer un pays d'une zone à une autre est un simple `UPDATE` de `zone_id`, sans toucher à la clé primaire.
      - L'unicité du pays (`UniqueEntity`) donne un message propre : « Ce pays appartient déjà à une zone ».
      - *Écarté — pays en collection dans la zone* : retirer puis rajouter un pays dans une même soumission (insertion avant suppression), ou modifier un code existant (clé primaire), provoquerait une 500.
    - **Effet sur les commandes en cours.**
      - Les commandes déjà créées ne sont pas touchées : le port y est figé (ADR 0002).
      - Un checkout en cours dont le port change est arrêté par le contrôle du TTC affiché (ADR 0003 §5), avec retour au récapitulatif.
      - Un pays retiré devient non livrable (`UndeliverableCountryException` au checkout).
      - Le formulaire affiche ces conséquences en aide.
    - **Suppressions.**
      - Une zone qui contient encore des pays ne se supprime pas (point 7). Ses tarifs partent en CASCADE.
      - Un pays se supprime librement, avec une confirmation (« ce pays ne sera plus livrable »).
      - Un tarif disparaît en le retirant de la collection (`orphanRemoval`), sous réserve de `validateRates()`.
    - **Limite connue** : échanger les seuils de deux tarifs dans une même soumission peut violer temporairement l'index unique (`uniq_shipping_rate_zone_min`), car Doctrine exécute les `UPDATE` un par un. Cela donne une 409 ou une 500. Il faut le faire en deux fois ; le guide d'administration le documente.

14. **Expédition suivie et email au client** (demandé par l'humain).
    - **Schéma** : trois colonnes nullables sur `orders` :

      | Colonne | Type | Rôle |
      |---|---|---|
      | `carrier` | `VARCHAR(20)` | transporteur (`enum App\Shipping\Carrier: string`) |
      | `tracking_number` | `VARCHAR(64)` | numéro de suivi, normalisé (majuscules, sans espaces) |
      | `shipped_at` | `DATETIME` (immutable) | date d'expédition |

      Trois contraintes `CHECK`, écrites à la main dans la migration, sur le modèle des champs de paiement :
      - `chk_orders_shipped_status` : `(status <> 'shipped' OR shipped_at IS NOT NULL) AND (shipped_at IS NULL OR status IN ('shipped', 'refunded'))`. Une commande `refunded` n'a pas forcément été expédiée ;
      - `chk_orders_carrier_shipped` : `(carrier IS NULL) = (shipped_at IS NULL)` ;
      - `chk_orders_tracking` : `(tracking_number IS NULL OR carrier IS NOT NULL) AND (shipped_at IS NULL OR tracking_number IS NOT NULL OR addresses_anonymized_at IS NOT NULL)`. Le numéro est obligatoire à l'expédition ; seule la purge RGPD peut l'effacer.

      Reprise des données : la migration renseigne d'abord les commandes déjà `shipped` (bases de dev), avec `shipped_at = updated_at`, `carrier = 'other'` et `tracking_number = 'NON-RENSEIGNE'`.
    - **Contexte obligatoire**, comme `PaymentResult` pour `pay` :
      - `App\Shipping\ShipmentDetails` est une `final readonly class` (`Carrier $carrier`, `string $trackingNumber`) avec `CONTEXT_KEY = 'shipment'`. Son constructeur normalise et valide le numéro : `^[A-Z0-9][A-Z0-9-]{3,39}$`.
      - L'écouteur `OrderShipmentRecorder` (`workflow.order_process.transition.ship`) exige ce contexte et appelle `Order::recordShipment(Carrier, string, \DateTimeImmutable)`. Sans contexte, il lève une `\LogicException`.
      - `recordShipment()` est réservée à cet écouteur (vérifié par un test d'architecture). Elle exige le statut `paid` et refuse un second appel.
    - **Saisie** : l'action « Expédier » de l'admin ouvre un formulaire (transporteur parmi les cas de l'enum, numéro de suivi), validé côté serveur. Le contrôleur appelle `AdminOrderTransitioner::ship()`.
    - **Email** : l'écouteur `OrderShippedSubscriber` (`workflow.order_process.completed.ship`) appelle `App\Mailer\OrderShippedMailer::send()`.
      - L'email est un `TemplatedEmail` routé vers le transport `async` : il est inséré dans `messenger_messages` dans la transaction de `ship`, donc annulé avec elle. Il est rendu par le worker.
      - Le contexte est **scalaire seulement** : référence, prénom de facturation, transporteur (libellé), numéro, URL de suivi éventuelle, lignes (nom et quantité), adresse de livraison formatée, URL de la commande.
      - Si le compte est anonymisé, **aucun email** n'est envoyé (journal `info`) : l'adresse `@anonyme.invalid` n'est pas joignable. Une commande payée d'un compte anonymisé garde son adresse de livraison et reste expédiable.
      - Le test d'architecture « un seul expéditeur de mail » est élargi à `OrderShippedMailer`.
    - **Affichage** : « Mes commandes » (détail) affiche « Expédiée le … par {transporteur}, suivi {numéro} », avec un lien externe (`rel="noopener noreferrer"`) seulement si le transporteur a une URL de suivi. Le détail de l'admin affiche les mêmes informations.
    - **Démo** : la commande expédiée de `DemoStory` passe par `AdminOrderTransitioner::ship()` (transporteur Colissimo, numéro `DEMO…`), comme `pay` passe par le handler. Un troisième email est donc mis en file au chargement des fixtures.
    - **RGPD** : `Order::anonymizeAddresses()` efface aussi `tracking_number` : chez le transporteur, ce numéro permet de retrouver le nom et l'adresse. `carrier` et `shipped_at` sont conservés, car ils ne sont pas personnels. La purge `app:rgpd:anonymiser-adresses-commandes` en hérite sans changement de code.
    - *Écarté — entité `Shipment` (plusieurs colis par commande)* : superflue tant qu'une commande part en un seul envoi.
    - *Écarté — email envoyé par le contrôleur après le commit* : contraire au modèle de l'ADR 0004, et l'email pourrait être perdu.
    - *Écarté — transporteur en texte libre* : pas d'URL de suivi possible, et des fautes de saisie.

## Conséquences

- Les points I4 et I6 de l'audit de l'étape 10 sont traités.
- `ship` exige désormais un `ShipmentDetails`. Les appels existants échouent tant qu'ils ne le fournissent pas : `tests/Support/CreeDesCommandes.php`, `OrderWorkflowTest`, `PaiementWorkflowTest` et `DemoStory`. Le plan liste ces corrections.
- Les tests d'architecture sont étendus :
  - `OrderTransition::Ship` n'apparaît que dans `AdminOrderTransitioner` ;
  - `->recordShipment(` n'apparaît que dans `OrderShipmentRecorder` ;
  - `->setStockLevel(` n'apparaît que dans `StockAdjuster` ;
  - aucun `MoneyField` ni `MoneyType` dans `src/`.
- Les transitions sont tracées par l'`audit_trail` du workflow. Les ajustements de stock et les changements de rôle le sont par un journal `info`, sans données personnelles. Il n'y a pas de journal d'audit en base.
- Les emails d'expédition sérialisés s'ajoutent aux données personnelles de `messenger_messages` : cela aggrave le point ouvert B3 (purge à prévoir).

## Réponses de l'humain (2026-12-06)

1. **Remboursement depuis l'admin : non.** À traiter avec Stripe. L'admin propose `ship` et `cancel` seulement.
2. **Promouvoir et rétrograder `ROLE_ADMIN` dans l'admin : oui**, avec les garde-fous du point 10. La commande console est maintenue.
3. **Produit déjà commandé : suppression refusée** (on le dépublie). Un produit jamais commandé peut être supprimé.
4. **Anonymisation d'un compte client par l'admin : oui**, via `AccountAnonymizer`, avec confirmation. Refusée pour un administrateur et pour soi-même.
5. **CRUD zones, pays et tarifs de livraison : oui, à l'étape 11** (contraire à la recommandation initiale) : point 13.
6. **Expédition : numéro de suivi et email au client** (contraire à la recommandation initiale) : point 14.
7. **Nom et email d'un client : lecture seule.**

## Question ouverte (non bloquante)

- **Liste des transporteurs et URL de suivi.** Proposition :
  - `bpost`, `postnl`, `dhl`, `ups`, `colissimo`, `mondial_relay` et `other` (« Autre transporteur ») ;
  - **sans lien de suivi à l'étape 11** : la méthode `Carrier::trackingUrl()` renvoie `null` pour tous les cas tant que les formats d'URL n'ont pas été confirmés.

  Les URL validées s'ajouteront dans l'enum, sans migration.
