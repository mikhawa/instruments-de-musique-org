# Plan — Étape 11 : back-office EasyAdmin

- **Décisions :** [ADR 0005](../decisions/0005-back-office-easyadmin.md) (et ADR 0001 à 0004)
- **Version :** `easycorp/easyadmin-bundle` **v5.10.4** (URL lisibles seulement, routes par `#[AdminDashboard]` / `#[AdminRoute]`) ; `config/routes/easyadmin.yaml` existe déjà (`type: easyadmin.routes`) ; `src/Controller/Admin/` est absent.
- **Enchaînement :**
  - `dev-symfony` : lots 1, 4, 5 et 6 (services métier, actions personnalisées) ;
  - `admin-crud` : lots 2 et 3 (configuration des CRUD) ;
  - `testeur` : lot 7 (compléments et revue des tests livrés par lot) ;
  - `auditeur-securite` : lot 8 ;
  - `verificateur` : lot 9 ;
  - `redacteur-docs` : lot 10.
- **Hors périmètre :**
  - remboursement (sauf réponse contraire à la question 1) ;
  - restitution de stock, registre de mouvements de stock ;
  - CRUD des zones et tarifs de livraison (question 5) ;
  - numéro de suivi et email d'expédition (question 6) ;
  - journal d'audit en base ;
  - double authentification ou filtrage IP de `/admin` ;
  - glisser-déposer pour l'ordre d'affichage (`position` reste un entier saisi).
- **Prérequis :** fusion de la branche de l'étape 10 (faite : `61cce8d`). Les questions 1 à 7 (fin de plan) conditionnent une partie des lots 1, 3, 5 et 6. Les éléments concernés sont marqués **[Q n]**. Les lots 1, 2 et 4 peuvent démarrer sans les réponses.

## 0. Invariants et règles transverses

### 0.1 Invariants à préserver

- Montants en centimes `int`, **aucun `float`**, y compris dans les formulaires : `EuroCentsType`, jamais `MoneyField` ni `MoneyType`. Affichage par `MoneyExtension::format()` (filtre `money`). Aucun recalcul de TVA : TTC produit = `Product::getPriceInclVatInCents()`, montants de commande lus sur `Order` et `OrderItem`.
- Clés primaires :
  - slugs (`InstrumentFamily`, `Instrument`, `Menu`, `Product`) : saisis à la création seulement, **absents** du formulaire d'édition ;
  - UUIDv7 (`Order`, `User`) : jamais saisis. Exiger `Requirement::UUID_V7` sur `entityId` dans les routes d'action personnalisées d'`Order` et de `User`.
- `OrderItem` reste un snapshot : le détail de commande lit `productName`, `productImage` et les montants figés, jamais `item.product.*`. Un lien vers le produit est permis s'il existe encore.
- **Jamais `setStatus()`, jamais `WorkflowInterface::apply()` direct.** Toute transition passe par `OrderWorkflow::apply()`, dans la transaction ouverte par `AdminOrderTransitioner`. `pay` et `checkout` ne sont **jamais** proposés dans l'admin. `PaymentGatewayInterface` n'est pas concernée par l'étape 11 (sauf si la question 1 reçoit un oui).
- Le stock n'est écrit que par `StockKeeper` (paiement), par `StockAdjuster` (admin) et par le formulaire de **création** de produit.
- **Aucune exception pour un cas métier attendu dans `wrapInTransaction()`** : les services renvoient une `enum` de résultat.
- CSRF : chaque action POST personnalisée appelle `CsrfProtectedTrait::denyUnlessCsrfValid()` en première ligne (vraie 403). Jamais `#[IsCsrfTokenValid]`. Les actions natives d'EasyAdmin (`delete`, bascule booléenne) gardent leur propre jeton.
- Contrôleurs CRUD maigres : configuration des champs et traduction « résultat → message flash » seulement. Aucune requête Doctrine dans un contrôleur, ni de règle métier.
- PHPStan niveau 8 sans baseline. `AbstractCrudController` est générique (`@extends AbstractCrudController<Product>`) : typer chaque contrôleur. php-cs-fixer, `declare(strict_types=1);`, libellés et messages en français.

### 0.2 Carte des routes (préfixe `/admin`, noms préfixés `admin_`)

Chemins en français, déclarés par `#[AdminRoute(path: '/…', name: '…')]` **sur la classe** de chaque contrôleur CRUD :

| Contrôleur | Chemin | Nom de route (préfixe) |
|---|---|---|
| `InstrumentFamilyCrudController` | `/admin/familles` | `admin_famille_` |
| `InstrumentCrudController` | `/admin/instruments` | `admin_instrument_` |
| `MenuCrudController` | `/admin/menus` | `admin_menu_` |
| `MenuItemCrudController` | `/admin/entrees-de-menu` | `admin_entree_menu_` |
| `ProductCrudController` | `/admin/produits` | `admin_produit_` |
| `OrderCrudController` | `/admin/commandes` | `admin_commande_` |
| `UserCrudController` | `/admin/utilisateurs` | `admin_utilisateur_` |

Actions personnalisées (toutes sous `IsGranted('ROLE_ADMIN')`) :

| Action | Méthode | Chemin | Lot |
|---|---|---|---|
| Ajuster le stock | GET + POST | `/admin/produits/{entityId}/stock` | 4 |
| Expédier | POST | `/admin/commandes/{entityId}/expedier` | 5 |
| Annuler | POST | `/admin/commandes/{entityId}/annuler` | 5 |
| Rembourser **[Q 1]** | POST | `/admin/commandes/{entityId}/rembourser` | 5 |
| Promouvoir / retirer administrateur **[Q 2]** | POST | `/admin/utilisateurs/{entityId}/promouvoir`, `…/retrograder` | 6 |
| Anonymiser **[Q 4]** | POST | `/admin/utilisateurs/{entityId}/anonymiser` | 6 |

Après chaque lot qui ajoute des routes, contrôler avec `docker compose exec php php bin/console debug:router | grep admin_`. Les tests obtiennent les URL par le routeur, jamais en dur.

### 0.3 Tests : exécutions ciblées

La suite complète dure environ 9 minutes : **une seule exécution complète**, au lot 9 (`verificateur`). Chaque lot ne lance que ses propres tests :

```
docker compose exec php php bin/phpunit tests/Unit
docker compose exec php php bin/phpunit tests/Integration/Admin
docker compose exec php php bin/phpunit tests/Functional/Admin
docker compose exec php php bin/phpunit --filter <NomDuTest>
```

Rappel : **jamais deux `bin/phpunit` en même temps** (Foundry recrée `app_test`).

### 0.4 Schéma

**Aucune migration.** `doctrine:schema:validate` doit rester « in sync ».

### 0.5 Test existant à modifier

`tests/Functional/AuthentificationTest.php` (vers la ligne 151) suppose qu'aucune route `/admin` n'existe. Il est remplacé au lot 2 par de vrais tests d'accès : un anonyme est redirigé vers `/connexion`, un `ROLE_USER` reçoit une 403, un `ROLE_ADMIN` une 200. Cela solde le point ouvert « vrai test 403 sur `/admin` ».

---

## Lot 1 — Services métier de l'admin (`dev-symfony`)

Aucun contrôleur dans ce lot. Tout est testable sans EasyAdmin.

### 1.1 Fichiers

| Fichier | Statut | Rôle |
|---|---|---|
| `src/Admin/AdminOrderTransitioner.php` | créé | 1.2 |
| `src/Admin/AdminTransitionResult.php` | créé | `enum` : `Applied`, `NotAllowed` (transition impossible depuis l'état courant ou garde bloquante) |
| `src/Inventory/StockAdjuster.php` | créé | 1.3 |
| `src/Inventory/StockAdjustmentResult.php` | créé | `enum` : `Adjusted`, `Unchanged`, `StockChanged`, `ProductGone` |
| `src/Inventory/StockAdjustment.php` | créé | `final readonly class` : `StockAdjustmentResult $result`, `?int $currentStock` (valeur relue sous verrou, pour le message) |
| `src/Repository/ProductRepository.php` | modifié | `setStockLevel(string $slug, int $stock): void` : `UPDATE product SET stock = :stock WHERE slug = :s` (DBAL, sans toucher `updated_at`) ; `\LogicException` hors transaction ; `\InvalidArgumentException` si `$stock < 0` ou `> 4294967295` |
| `src/Repository/ProductRepository.php` | modifié | `countPublishedOutOfStock(): int` (tableau de bord) |
| `src/Repository/OrderRepository.php` | modifié | `countByStatus(OrderStatus $status): int` (tableau de bord) |
| `src/Security/AdminRoleManager.php` | créé | 1.4 |
| `src/Security/AdminRoleChangeResult.php` | créé | `enum` : `Granted`, `Revoked`, `AlreadyAdmin`, `NotAdmin`, `SelfRevocation`, `LastAdmin`, `Anonymized` |
| `src/Repository/UserRepository.php` | modifié | `lockActiveAdmins(): list<User>` : comptes non anonymisés dont `roles` contient `"ROLE_ADMIN"`. Requête native `roles LIKE '%"ROLE_ADMIN"%'` + `FOR UPDATE`, ordonnée par `id`, hydratée par `ResultSetMappingBuilder` ou relue par identifiants. `\LogicException` hors transaction |
| `src/Command/AdminRoleCommand.php` | créé | `app:utilisateur:role-admin <email> [--retirer]` (1.5) |
| `src/Admin/DeletionGuard.php` | créé | 1.6 |
| `src/EventSubscriber/Admin/DeletionGuardSubscriber.php` | créé | 1.6 |
| `src/Form/Type/EuroCentsType.php` | créé | 1.7 |
| `src/Form/DataTransformer/EuroCentsTransformer.php` | créé | 1.7 |
| `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` | modifié | nouvelle garde `guard.ship` : bloquée si `getAddressesAnonymizedAt() !== null` (ADR 0005 §4) |

### 1.2 `App\Admin\AdminOrderTransitioner`

```php
final class AdminOrderTransitioner
{
    /** Transitions proposées dans l'admin. Jamais Pay ni Checkout. Refund selon la question 1. */
    public const array ALLOWED = [OrderTransition::Ship, OrderTransition::Cancel];

    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {}

    /** @return list<OrderTransition> transitions admin possibles maintenant (sans verrou : affichage des boutons) */
    public function availableTransitions(Order $order): array;

    /** @throws \InvalidArgumentException transition hors liste blanche (erreur de programmation) */
    public function apply(Order $order, OrderTransition $transition, User $admin): AdminTransitionResult;
}
```

`apply()` :

1. Hors `ALLOWED` : `\InvalidArgumentException`, levée **avant** la transaction.
2. Dans `wrapInTransaction()` :
   1. `refresh($order, LockMode::PESSIMISTIC_WRITE)` ;
   2. `!$this->workflow->can($order, $transition)` → `NotAllowed` ;
   3. `$this->workflow->apply($order, $transition, ['actor' => 'admin'] + (Cancel ? ['cancel_reason' => 'admin'] : []))` → `Applied`.
3. Journal `info` : UUID de la commande, référence, transition, UUID de l'administrateur.

Concurrence : `PaymentResultHandler` verrouille la même ligne. Les deux traitements sont donc sérialisés : une annulation par l'admin suivie d'un paiement donne `NotPayable` (journal `warning` existant) ; un paiement suivi d'une annulation donne `NotAllowed`.

`availableTransitions()` = `array_intersect` de `OrderWorkflow::enabledTransitions()` et de `ALLOWED`, ordre conservé.

### 1.3 `App\Inventory\StockAdjuster`

```php
final class StockAdjuster
{
    public function adjust(string $slug, int $expectedStock, int $newStock, User $admin): StockAdjustment;
}
```

- `$newStock < 0` → `\InvalidArgumentException`. La validation du formulaire l'empêche en amont.
- Dans `wrapInTransaction()` :
  1. `$levels = $this->products->lockStockLevels([$slug])` (`FOR UPDATE`, même requête que le paiement) ;
  2. slug absent → `ProductGone` ;
  3. `$levels[$slug] !== $expectedStock` → `StockChanged` avec `currentStock`, **sans écriture** ;
  4. `$newStock === $expectedStock` → `Unchanged`. Ce test évite aussi le piège du nombre de lignes modifiées, qui vaut 0 quand la valeur ne change pas sous MariaDB ;
  5. `setStockLevel($slug, $newStock)` → `Adjusted`.
- Journal `info` : slug, ancien stock, nouveau stock, UUID de l'administrateur.
- Les entités `Product` déjà chargées gardent l'ancien stock en mémoire. Le contrôleur redirige après l'appel, ce qui suffit.

### 1.4 `App\Security\AdminRoleManager`

```php
final class AdminRoleManager
{
    public function grant(User $target): AdminRoleChangeResult;
    /** $actor null = console (pas de contrôle « soi-même ») */
    public function revoke(User $target, ?User $actor): AdminRoleChangeResult;
}
```

- `grant()` : compte anonymisé → `Anonymized` ; déjà `ROLE_ADMIN` → `AlreadyAdmin` ; sinon `setRoles([...rôles stockés, 'ROLE_ADMIN'])` puis `flush` dans une transaction → `Granted`.
- `revoke()`, dans `wrapInTransaction()` :
  1. `$actor` égal à `$target` → `SelfRevocation` ;
  2. `$admins = $this->users->lockActiveAdmins()`. Ce verrou sérialise deux révocations croisées ;
  3. cible absente de `$admins` → `NotAdmin` ;
  4. `count($admins) <= 1` → `LastAdmin` ;
  5. retrait de `ROLE_ADMIN` des rôles stockés → `Revoked`.
- Journal `info` : UUID de la cible, UUID de l'acteur (ou `console`), changement. Pas d'email dans le journal.
- Seule `ROLE_ADMIN` est manipulée. `setRoles()` n'est appelé que par ce service, `UserRegistrar`, `User::anonymize()` (interne) et les factories : contrôle par test d'architecture au lot 7.

### 1.5 Commande `app:utilisateur:role-admin`

- Argument `email`, option `--retirer`.
- Email inconnu : code 1 avec un message.
- Résultat traduit en message `SymfonyStyle` (`success`, `warning` ou `error`). Code 0 pour `Granted`, `Revoked`, `AlreadyAdmin` et `NotAdmin` ; code 1 sinon.
- Usage : premier administrateur en préproduction, ou dépannage. À documenter au lot 10.

### 1.6 Suppressions : `DeletionGuard` et son écouteur

- `DeletionGuard::blockersFor(object $entity): list<string>`, par requêtes `COUNT` (DQL dans les repositories concernés : `countByFamily`, `countByTargetFamily`, `countByTargetInstrument`…) :
  - `InstrumentFamily` : instruments, menus (`Menu.family`), entrées de menu (`targetFamily`). Exemple : « Cette famille contient 3 instrument(s) : dépubliez-la plutôt, ou rattachez-les ailleurs. » ;
  - `Instrument` : entrées de menu (`targetInstrument`). Les produits liés passent à NULL (`SET NULL`) : ce n'est pas un blocage, mais le message de confirmation le signale ;
  - `Product` **[Q 3]** : lignes de commande qui le référencent (`OrderItemRepository::countByProduct`). Selon la recommandation, toute ligne bloque ;
  - autres entités : `[]`.
- `DeletionGuardSubscriber` écoute `BeforeEntityDeletedEvent` d'EasyAdmin. Si la liste n'est pas vide :
  - un message flash `danger` par blocage ;
  - `$event->setResponse(new RedirectResponse(<URL de détail de l'entité>, 303))` (`AdminUrlGeneratorInterface`), puis `stopPropagation()` ;
  - aucune écriture.
- `RequestStack` sert aux messages flash. Le service ne lève jamais d'exception.

### 1.7 `EuroCentsType`

- Parent `TextType`, `invalid_message` « Montant invalide : utilisez par exemple 19,99. », `attr.inputmode = decimal`.
- `EuroCentsTransformer` :
  - `transform(?int)` : `null` → `''` ; `1999` → `'19,99'` ; `5` → `'0,05'` (division entière et `%`, `sprintf('%d,%02d')`) ;
  - `reverseTransform(?string)` :
    - on retire les espaces ;
    - `''` → `null` ;
    - sinon, l'expression `^(\d{1,7})(?:[.,](\d{1,2}))?$` doit correspondre, sinon `TransformationFailedException` ;
    - les décimales sont complétées à droite par des `0` jusqu'à 2 chiffres ;
    - résultat : `(int) $entier * 100 + (int) $decimales`. **Aucune opération flottante.**
- Les bornes (`Positive`) restent portées par l'entité.

### 1.8 Vérification du lot

```
docker compose exec php php bin/console lint:container
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php php bin/phpunit tests/Unit
docker compose exec php php bin/phpunit tests/Integration/Admin
```

Tests livrés avec le lot (`dev-symfony`, complétés au lot 7) :

- `tests/Unit/Form/EuroCentsTransformerTest.php` : `19,99` / `19.99` → 1999 ; `0,5` → 50 ; `7` → 700 ; `1 234,56` → 123456 (espaces retirés) ; `19,999`, `-1`, `1e3`, `abc` et `19,` rejetés ; transformation inverse.
- `tests/Integration/Admin/AdminOrderTransitionerTest.php` :
  - `ship` depuis `paid` → `shipped` ;
  - `ship` depuis `pending_payment` → `NotAllowed` ;
  - `cancel` depuis `pending_payment` → `cancelled`, colonnes de paiement NULL ;
  - `cancel` depuis `paid` → `NotAllowed`, rien n'est écrit ;
  - `Pay` ou `Checkout` → `\InvalidArgumentException` ;
  - `ship` sur des adresses anonymisées → `NotAllowed` (nouvelle garde) ;
  - l'EntityManager reste ouvert dans tous les cas.
- `tests/Integration/Admin/StockAdjusterTest.php` :
  - `Adjusted` (relecture SQL) ;
  - `StockChanged` après un `UPDATE` SQL concurrent simulé : valeur courante renvoyée, rien n'est écrit ;
  - `Unchanged` ;
  - `ProductGone` ;
  - stock négatif → exception ;
  - `updated_at` du produit inchangé.
- `tests/Integration/Admin/AdminRoleManagerTest.php` : `Granted`, `AlreadyAdmin`, `Anonymized`, `Revoked`, `SelfRevocation`, `LastAdmin`, `NotAdmin` ; console (`actor` null) incluse.
- `tests/Integration/Admin/DeletionGuardTest.php` : messages par cas, `[]` si aucun lien.
- `tests/Integration/Admin/AdminRoleCommandTest.php` (`CommandTester`) : promotion, retrait, email inconnu.

---

## Lot 2 — Tableau de bord et CRUD éditoriaux (`admin-crud`)

### 2.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/DashboardController.php` | créé | `#[AdminDashboard(routePath: '/admin', routeName: 'admin')]`, `#[IsGranted('ROLE_ADMIN')]`. `configureDashboard()` : titre « Instruments de musique — administration », `setLocales(['fr'])`. `configureAssets()` : `addAssetMapperEntry('admin')`. `configureMenuItems()` : sections « Contenu » (Familles, Instruments, Menus, Entrées de menu), « Boutique » (Produits, Commandes), « Clients » (Utilisateurs), puis « Retour au site » (`linkToRoute('app_home')`). `index()` rend `admin/dashboard.html.twig` avec `countByStatus(PendingPayment)`, `countByStatus(Paid)` (« à expédier ») et `countPublishedOutOfStock()` |
| `templates/admin/dashboard.html.twig` | créé | étend `@EasyAdmin/page/content.html.twig` ; trois compteurs avec liens vers les index filtrés |
| `src/Controller/Admin/InstrumentFamilyCrudController.php` | créé | 2.2 |
| `src/Controller/Admin/InstrumentCrudController.php` | créé | 2.2 |
| `src/Controller/Admin/MenuCrudController.php` | créé | 2.3 |
| `src/Controller/Admin/MenuItemCrudController.php` | créé | 2.3 |
| `templates/admin/field/texte_riche.html.twig` | créé | affichage en détail : `{{ field.value\|sanitize_html('app.rich_text') }}` (jamais `\|raw`) |
| `assets/admin.js` | créé | `document.addEventListener('trix-file-accept', e => e.preventDefault())` + import de `assets/styles/admin.css` |
| `assets/styles/admin.css` | créé | masque `.trix-button-group--file-tools` |
| `importmap.php` | modifié | entrée `admin` (`'path' => './assets/admin.js', 'entrypoint' => true`) |
| `templates/base.html.twig` | modifié | lien « Administration » dans l'en-tête si `is_granted('ROLE_ADMIN')` |
| `tests/Functional/AuthentificationTest.php` | modifié | §0.5 |

### 2.2 Familles et instruments

Règles communes :

- `#[IsGranted('ROLE_ADMIN')]` ; `#[AdminRoute]` de classe (§0.2) ;
- `configureCrud()` : libellés français (singulier et pluriel), tri `position ASC, name ASC`, `addFormTheme('@VichUploader/Form/fields.html.twig')`, `setSearchFields(['name', 'slug'])` ;
- `configureActions()` : `disable(Action::BATCH_DELETE)`, ajout de `Action::DETAIL` sur l'index ;
- `configureFilters()` : `isPublished` (et `family` pour les instruments).

Champs :

| Champ | Index | Détail | Création | Édition |
|---|---|---|---|---|
| `slug` | `TextField` | oui | `SlugField::new('slug')->setTargetFieldName('name')->onlyWhenCreating()` | **absent** |
| `name` | oui | oui | oui | oui |
| `family` (instrument) | `AssociationField` | oui | oui (autocomplétion) | oui |
| `presentation`, `history` (instrument) | non | `TextEditorField` + `setTemplatePath('admin/field/texte_riche.html.twig')` | `TextEditorField` | idem |
| image | `ImageField::new('imageFilename')->setBasePath('/uploads/families')` (ou `/instruments`) | oui | `TextField::new('imageFile')->setFormType(VichImageType::class)->setFormTypeOptions(['allow_delete' => true, 'download_uri' => false])` | idem |
| `position` | `IntegerField` | oui | oui | oui |
| `isPublished` | `BooleanField` (bascule) | oui | oui | oui |
| `createdAt`, `updatedAt` | non | `DateTimeField` | non | non |

Aide affichée sous le slug : « Identifiant d'URL définitif : il ne pourra plus être modifié. »

### 2.3 Menus et entrées

- `Menu` :
  - champs : `slug` (même règle que ci-dessus), `name`, `family` (`AssociationField`, optionnel), `position`, `isPublished` ;
  - en détail : nombre d'entrées et lien vers l'index des entrées filtré sur ce menu ;
  - la suppression supprime ses entrées (CASCADE). Message de confirmation : « Les entrées de ce menu seront supprimées. »
- `MenuItem` (CRUD séparé, pas de `CollectionField` imbriqué : les erreurs de la contrainte `Callback` s'y affichent mal) :
  - champs : `menu` (`AssociationField`, obligatoire), `label`, `targetFamily`, `targetInstrument` (autocomplétion), `url` (**`TextField`**, pas `UrlField` : les chemins internes `/…` sont permis), `position`, `isPublished` ;
  - en index : colonne « Cible » (`getTargetType()` traduit, puis nom ou URL) ;
  - texte d'aide sur le bloc de cibles : « Renseignez exactement une cible : une famille, un instrument ou une URL (chemin interne « /… » ou adresse http(s)). » ;
  - la contrainte `Assert\Callback` existante (`validateTarget`) s'affiche sur `targetFamily`. Le `CHECK` SQL reste le filet ;
  - filtres `menu`, `isPublished` ; tri `menu ASC, position ASC`.

### 2.4 Vérification du lot

```
docker compose exec php php bin/console debug:router | grep admin_
docker compose exec php php bin/console lint:container && docker compose exec php php bin/console lint:twig templates/
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php php bin/phpunit tests/Functional/Admin tests/Functional/AuthentificationTest.php
```

Contrôle manuel : `http://localhost:8000/admin` avec `admin@example.test`. Vérifier que les ressources d'EasyAdmin sont servies (`public/bundles/easyadmin`, `assets:install`).

Tests livrés avec le lot (`tests/Functional/Admin/`, base `AdminWebTestCase` qui étend `CommandeWebTestCase` et ajoute `connecterAdmin()` et `urlAdmin(string $route, array $params = [])`) :

- `AccesAdminTest` : sur `/admin`, sur un index CRUD et (au lot 5) sur une action POST : anonyme → redirection vers `/connexion` ; `ROLE_USER` → **403** ; admin → 200.
- `FamilleAdminTest`, `InstrumentAdminTest` :
  - création avec slug → ligne en base ;
  - formulaire d'édition sans champ `slug` ;
  - POST d'édition avec un champ `slug` forgé → formulaire invalide (champ en trop), slug inchangé ;
  - slug en double ou mal formé → erreur affichée ;
  - texte riche avec `<script>` enregistré → page publique sans `<script>` (sanitizer) et détail admin sans `<script>`.
- `MenuAdminTest` : création d'un menu et d'une entrée vers une famille ; entrée sans cible, ou avec deux cibles → message « exactement une cible », aucune ligne ; URL `javascript:` → refusée ; URL `/familles/cordes` → acceptée.
- `SuppressionAdminTest` :
  - famille avec instruments → 303 vers le détail, message flash, famille toujours en base, **pas de 409** ;
  - famille sans lien → supprimée ;
  - instrument visé par une entrée de menu → bloqué ;
  - action `batchDelete` absente des index.

---

## Lot 3 — CRUD produits (`admin-crud`)

### 3.1 `src/Controller/Admin/ProductCrudController.php` (créé)

| Champ | Index | Détail | Création | Édition |
|---|---|---|---|---|
| `slug` | oui | oui | `SlugField` (`onlyWhenCreating`) | **absent** |
| `name` | oui | oui | oui | oui |
| `instrument` | `AssociationField` | oui | autocomplétion, facultatif | idem |
| `description` | non | `TextEditorField` + gabarit nettoyé | `TextEditorField` | idem |
| `priceExclVatInCents` | `formatValue` → `money` (« Prix HT ») | oui | `Field::new('priceExclVatInCents', 'Prix HT (€)')->setFormType(EuroCentsType::class)` | idem |
| prix TTC | `Field::new('priceInclVatInCents')` en lecture, `money` | oui | non | non |
| `vatRateBasisPoints` | `ChoiceField` (`0 %`, `6 %`, `12 %`, `21 %` → 0 / 600 / 1200 / 2100) | oui | oui | oui |
| `stock` | `IntegerField` | oui | `IntegerField` (stock initial, `min: 0`) | **absent** (ADR 0005 §5) |
| image | `ImageField` `/uploads/products` | oui | `VichImageType` (`allow_delete: true`) | idem |
| `isPublished` | bascule | oui | oui | oui |
| `createdAt`, `updatedAt` | non | oui | non | non |

- Filtres : `isPublished`, `instrument`, `stock` (`NumericFilter`, pour trouver les produits épuisés).
- `disable(Action::BATCH_DELETE)`.
- Suppression : gérée par `DeletionGuard` **[Q 3]**.
- Un prix modifié ne change aucune commande existante : snapshots (aide affichée).
- Le mapping Vich `products` garde les fichiers remplacés (`delete_on_update: false`) : c'est voulu, les snapshots y font référence.

### 3.2 Vérification et tests du lot

`bin/phpunit tests/Functional/Admin/ProduitAdminTest.php` :

- création avec « 19,99 » → `price_excl_vat_in_cents = 1999` ; « 19,999 » et « abc » → erreur ; taux 21 % ;
- formulaire d'édition **sans** champ `stock` ; POST d'édition avec `stock` forgé → formulaire invalide, stock inchangé ;
- **édition éditoriale concurrente d'une vente** : charger le formulaire, décrémenter le stock en SQL, soumettre une modification du nom → le stock relu vaut la valeur décrémentée (pas de réécriture) ;
- envoi d'une image (copie d'un fichier de `fixtures/images/` dans un répertoire temporaire, `UploadedFile` en mode test) → `image_filename` renseigné. Nettoyer le fichier créé dans `public/uploads/products/` ;
- index : prix affichés par `money` (« 19,99 € »).

---

## Lot 4 — Ajustement du stock (`dev-symfony`)

### 4.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/ProductCrudController.php` | modifié | action `adjustStock` |
| `src/Form/Admin/StockAdjustmentFormType.php` | créé | champs `expectedStock` (`HiddenType`, entier) et `newStock` (`IntegerType`, « Nouveau stock ») ; `csrf_token_id` = `'admin-stock-'.$slug` (option du type) |
| `src/Form/Admin/StockAdjustmentData.php` | créé | DTO mutable : `#[Assert\NotNull] #[Assert\PositiveOrZero] public ?int $expectedStock`, `#[Assert\NotNull] #[Assert\Range(min: 0, max: 1000000)] public ?int $newStock` |
| `templates/admin/product/stock.html.twig` | créé | étend `@EasyAdmin/page/content.html.twig` : nom, stock actuel, formulaire, rappel « Saisissez le stock réel ; si une vente a lieu entre-temps, l'ajustement sera refusé. » |

### 4.2 Action

```php
#[AdminRoute(path: '/{entityId}/stock', name: 'stock', options: ['methods' => ['GET', 'POST']])]
public function adjustStock(AdminContext $context, Request $request, StockAdjuster $adjuster): Response
```

- Action EasyAdmin `Action::new('adjustStock', 'Ajuster le stock')->linkToCrudAction('adjustStock')`, affichée en index et en détail. Un lien GET suffit : le GET n'écrit rien.
- GET : formulaire pré-rempli, avec `expectedStock = newStock = $product->getStock()`, valeur lue à l'affichage.
- POST valide : `adjust($slug, $data->expectedStock, $data->newStock, $admin)`, puis traduction du résultat :
  - `Adjusted` → `success` « Stock de « %s » : %d → %d. », redirection 303 vers le détail ;
  - `Unchanged` → `info` « Stock inchangé. » ;
  - `StockChanged` → `warning` « Le stock a changé entre-temps (%d actuellement, une vente a probablement eu lieu). Vérifiez et recommencez. », puis nouveau rendu du formulaire avec `expectedStock` = valeur courante ;
  - `ProductGone` → `danger`, redirection vers l'index.
- Le jeton CSRF est porté par le composant Form (`csrf_token_id` dédié, **à jeton de session**, hors de la liste `stateless_token_ids`). Un jeton invalide rend le formulaire invalide, sans écriture.

### 4.3 Tests du lot

`bin/phpunit tests/Functional/Admin/StockAdminTest.php` :

- GET → 200, stock affiché ;
- POST 5 → 8 → stock 8 en base ;
- POST avec `expectedStock` périmé (stock modifié en SQL entre le GET et le POST) → message « a changé entre-temps », stock non écrasé ;
- `newStock` négatif → erreur de formulaire ;
- jeton invalide → aucune écriture ;
- `ROLE_USER` → 403 ; anonyme → redirection vers la connexion.

---

## Lot 5 — Commandes : lecture seule et transitions (`dev-symfony`)

### 5.1 Fichiers

| Fichier | Statut | Contenu |
|---|---|---|
| `src/Controller/Admin/OrderCrudController.php` | créé | 5.2 et 5.3 ; `use CsrfProtectedTrait` |
| `templates/admin/order/detail.html.twig` | créé | étend `@EasyAdmin/crud/detail.html.twig` (5.4) |
| `templates/admin/action/post_csrf.html.twig` | créé | gabarit d'action : `<form method="post" action="{{ action.linkUrl }}">`, jeton caché `_token` = `csrf_token('admin-commande-' ~ action.name ~ '-' ~ entity.primaryKeyValue)`, bouton au libellé de l'action, `data-turbo="false"`. Reprendre les classes du composant `ea:Button` pour l'apparence. Ce gabarit sert aussi au lot 6 (préfixe de jeton passé par `action.htmlAttributes` ou une variable du gabarit) |

### 5.2 Configuration du CRUD

- `configureActions()` :
  - `disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)` ;
  - `add(Crud::PAGE_INDEX, Action::DETAIL)` ;
  - actions de transition en détail seulement : `Action::new('expedier', OrderTransition::Ship->label())->linkToCrudAction('ship')->setTemplatePath('admin/action/post_csrf.html.twig')->displayIf(fn (Order $o) => in_array(OrderTransition::Ship, $this->transitioner->availableTransitions($o), true))->askConfirmation(...)` ;
  - de même pour `annuler` (et `rembourser` **[Q 1]**).
- `configureCrud()` : tri `createdAt DESC` ; `setSearchFields(['reference', 'user.email', 'user.lastName'])` (jamais l'UUID binaire) ; libellés « Commande » / « Commandes ».
- `createIndexQueryBuilder()` : exclut `status = cart` (par sécurité) et joint `user`.
- `configureFilters()` : `status` (`ChoiceFilter` avec les cas de `OrderStatus` et leurs `label()`), `createdAt`, `paidAt`, `user` (`EntityFilter`).
- Champs (index et détail seulement, **aucun champ de formulaire**) :
  - `reference` ;
  - `user` (email ; « compte anonymisé » si anonymisé) ;
  - `status` (`formatValue` → `label()`, badge) ;
  - `totalInclVatInCents` (`money`) ;
  - `createdAt`, `paidAt` ;
  - en détail : `paymentGateway`, `paymentReference`, `addressesAnonymizedAt`, `updatedAt`.

### 5.3 Actions de transition

```php
#[AdminRoute(path: '/{entityId}/expedier', name: 'expedier', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
public function ship(AdminContext $context, Request $request): Response
```

Même schéma pour `cancel` (`/annuler`) et, selon la question 1, `refund` (`/rembourser`). Une méthode privée commune `transition(AdminContext, Request, OrderTransition)` :

1. `denyUnlessCsrfValid($request, 'admin-commande-'.<nom d'action>.'-'.$order->getId())` → 403 ;
2. `$result = $this->transitioner->apply($order, $transition, $admin)` ;
3. flash :
   - `Applied` → `success` « Commande %s : %s. » (libellé de la transition) ;
   - `NotAllowed` → `warning` « Action impossible : la commande %s est « %s ». » (statut relu) ;
4. redirection **303** vers le détail (`AdminUrlGeneratorInterface`).

Ordre : la règle `access_control` (403 pour `ROLE_USER`) passe avant `#[IsGranted]`, lui-même avant le CSRF (403) et le service. Un GET sur ces routes renvoie une **405**.

### 5.4 Gabarit de détail

Blocs ajoutés sous les champs :

- **Lignes** : table `productName`, quantité, PU HT, taux, HT, TVA et TTC de la ligne, montants par `money`. Lien vers le produit en admin si `item.product` existe encore ; sinon, la mention « produit supprimé ».
- **Totaux** : port HT et TVA, HT, TVA, TTC ; ventilation `order.vatSummary()`.
- **Adresses** : livraison et facturation (snapshots). Si `addressesAnonymizedAt` est renseigné, afficher « Adresses anonymisées le … ».
- **Paiement** : passerelle, référence, date ; bandeau « paiement simulé » si la passerelle vaut `fake`.

### 5.5 Tests du lot

`bin/phpunit tests/Functional/Admin/CommandeAdminTest.php` (données : `CreeDesCommandes`) :

- index : liste des commandes du client, filtre par statut, recherche par référence ;
- détail : lignes snapshot. Après renommage du produit en SQL, le détail affiche toujours l'ancien nom ;
- boutons : « Expédier » présent sur `paid` seulement, « Annuler » sur `pending_payment` seulement, **aucun** bouton « Payer » ;
- POST « expédier » avec un jeton valide (lu dans la page) → 303, flash, statut `shipped` en base ;
- POST « annuler » sur `pending_payment` → `cancelled` ; sur `paid` (jeton valide forgé) → flash « impossible », statut inchangé ;
- jeton absent, invalide, ou d'une autre commande / transition → **403**, statut inchangé ;
- GET sur la route d'action → 405 ;
- `ROLE_USER` en POST → 403 ; anonyme → redirection vers la connexion ;
- URL `edit`, `new` et `delete` d'une commande → refus (403 `ForbiddenActionException` : vérifier le code réel et l'asserter), base inchangée.

---

## Lot 6 — Utilisateurs (`dev-symfony`)

### 6.1 `src/Controller/Admin/UserCrudController.php` (créé)

- `disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)` ; `add(PAGE_INDEX, DETAIL)`.
- Champs (lecture seule) : `email`, `firstName`, `lastName`, rôles (« Administrateur » ou « Client », calculé), `createdAt`, `anonymizedAt`, nombre de commandes, avec un lien vers l'index des commandes filtré sur l'utilisateur. **Jamais `password`.**
- `setSearchFields(['email', 'firstName', 'lastName'])` ; filtre « administrateurs » et « anonymisés » ; tri `createdAt DESC`.
- **[Q 2]** Actions POST + CSRF (gabarit `post_csrf`, jetons `admin-utilisateur-<action>-<uuid>`) :
  - « Promouvoir administrateur » : affichée si le compte n'est pas admin et n'est pas anonymisé ;
  - « Retirer le rôle administrateur » : affichée si le compte est admin et n'est pas l'utilisateur connecté.

  Les deux passent par `AdminRoleManager`. Messages flash par résultat, redirection 303 vers le détail.
- **[Q 4]** Action « Anonymiser le compte » :
  - affichée si le compte n'est ni anonymisé, ni admin, ni l'utilisateur connecté ;
  - `askConfirmation` (« irréversible ; les commandes non payées seront annulées ») ;
  - le contrôleur revérifie ces conditions (elles ne sont pas confiées au seul affichage), puis appelle `AccountAnonymizer::anonymize()`.

### 6.2 Tests du lot

`bin/phpunit tests/Functional/Admin/UtilisateurAdminTest.php` :

- index et détail : le mot de passe haché n'apparaît nulle part (rechercher le préfixe `$2y$` ou `$argon` dans la réponse) ;
- `edit`, `new` et `delete` refusés ;
- **[Q 2]** promotion → `ROLE_ADMIN` en base ; le client promu accède à `/admin` ;
- **[Q 2]** retrait sur soi-même → refusé ; retrait d'un autre admin → effectué, et l'admin rétrogradé n'accède plus à `/admin` à sa requête suivante (redirection vers la connexion ou 403 : constater et asserter) ;
- **[Q 2]** dernier admin non anonymisé → `LastAdmin` (par le service, la condition étant inatteignable par l'UI) ;
- **[Q 4]** anonymisation d'un client avec une commande `pending_payment` → compte anonymisé, commande `cancelled`, adresses anonymisées ; anonymisation d'un admin → refusée ;
- jetons CSRF absents ou invalides → 403.

---

## Lot 7 — Tests complémentaires et architecture (`testeur`)

- Relecture des tests livrés aux lots 1 à 6 : couverture des cas des tableaux de résultat.
- `tests/Unit/Architecture/` (compléments) :
  - `src/Controller/Admin` et `src/Admin` ne contiennent ni `OrderTransition::Pay`, ni `OrderTransition::Checkout`, ni `->setStatus(`, ni `->recordPayment(`, ni `->setStock(` ;
  - `->setStockLevel(` n'apparaît que dans `Inventory/StockAdjuster.php` ;
  - aucun `MoneyField` ni `MoneyType` dans `src/` ;
  - aucun `#[IsCsrfTokenValid]` ;
  - chaque classe de `src/Controller/Admin` porte `#[IsGranted('ROLE_ADMIN')]` (par réflexion) ;
  - `->setRoles(` n'apparaît que dans `Security/AdminRoleManager.php`, `Service/UserRegistrar.php` et `Entity/User.php`.
- `PaiementUniquePointDEntreeTest` : vérifier qu'il reste vert, puisque `OrderTransition::Pay` n'apparaît toujours que dans le handler.
- Optionnel (groupe `concurrence`) : ajustement de stock pendant qu'un paiement tient le `FOR UPDATE`, sur le modèle de `PaiementConcurrenceTest`. L'ajustement attend, puis renvoie `StockChanged`.
- Exécution : `tests/Unit`, puis `tests/Integration/Admin`, puis `tests/Functional/Admin`, une à la fois.

## Lot 8 — Audit de sécurité (`auditeur-securite`)

Points prioritaires :

- aucune route `/admin/*` accessible sans `ROLE_ADMIN`, y compris les actions personnalisées et les points d'autocomplétion d'`AssociationField` (`autocomplete` d'EasyAdmin) ;
- CSRF sur toutes les actions qui écrivent ; aucune écriture en GET ;
- aucune écriture possible de `status`, des champs de paiement, du stock (hors ajustement), des slugs à l'édition, ni de `password` / `roles` par formulaire (champs forgés) ;
- XSS : textes riches (Trix → sanitizer), libellés d'entrées de menu, URL de menu (`javascript:`), noms de fichiers d'images ;
- envoi d'images : types MIME limités (`Assert\Image`), pas de SVG, taille maximale ;
- fuite de données personnelles : mot de passe haché absent, journaux sans email ;
- reprendre les points ouverts concernés : `trusted_hosts` et `trusted_proxies` avant la préproduction ; recommandation 2FA et filtrage IP de `/admin` (hors étape).

## Lot 9 — Vérification (`verificateur`)

```
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/
docker compose exec php php bin/console debug:router | grep admin_
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php php bin/console doctrine:fixtures:load -n
docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff
docker compose exec php php bin/phpunit
```

Contrôles de revue :

- `grep -rn -- '->setStatus(' src/` vide (hors déclaration) ;
- aucun `float` ni `MoneyField` ;
- aucun `|raw` ;
- aucun `#[IsCsrfTokenValid]` ;
- aucun `WorkflowInterface::apply()` hors `OrderWorkflow` ;
- aucune migration ajoutée.

## Lot 10 — Documentation (`redacteur-docs`)

- `docs/admin/back-office.md` (créé) : accès, création du premier administrateur (`app:utilisateur:role-admin`), règles (slug définitif, stock par ajustement, dépublier plutôt que supprimer, transitions possibles).
- `docs/architecture/overview.md` : section « Back-office » si le fichier est créé entre-temps.
- La session principale met à jour CLAUDE.md §1 et §4.2 bis (le dashboard existe ; `AdminOrderTransitioner`, `StockAdjuster`, `AdminRoleManager`, `DeletionGuard`, `EuroCentsType`). Ce n'est pas le rôle d'un sous-agent.

---

## Alternatives écartées (résumé ; détail dans l'ADR 0005)

- `status` éditable par `ChoiceField` : contourne le workflow et ses écouteurs.
- Transitions par lien GET (`linkToCrudAction` seul) : modification d'état déclenchable par préchargement.
- `renderAsForm()` d'EasyAdmin sans jeton : pas de CSRF.
- Champ `stock` éditable : mise à jour perdue face au paiement (I6).
- Ajustement de stock par différence : ne couvre pas l'inventaire physique, et l'arithmétique sur `INT UNSIGNED` est piégeuse.
- `#[ORM\Version]` sur `Product` : migration, et les `UPDATE` DBAL du paiement ne l'incrémentent pas.
- `MoneyField` / `MoneyType` (`divisor: 100`) : passage par un `float`.
- Laisser EasyAdmin afficher sa page 409 sur une suppression RESTRICT : page d'erreur brute, et EntityManager fermé.
- `CollectionField` d'entrées dans le formulaire du menu : validation `Callback` mal rattachée, formulaire lourd.
- CRUD `Address` : inutile (snapshots dans les commandes), contraire à la minimisation.
- Édition libre des rôles (`ArrayField`) : chaînes arbitraires, retrait de son propre accès.
- Réutiliser `CustomerOrderCanceller` pour l'annulation par l'admin : sémantique « propriétaire » et pas de liste blanche. Un service admin unique couvre `ship`, `cancel` (et `refund`).

## Questions pour l'humain

Voir l'ADR 0005, « Questions pour l'humain ». En résumé, avec les recommandations :

1. `refund` dans l'admin à l'étape 11 : **non** (pas de `refund()` dans la passerelle ; restitution de stock non tranchée).
2. Promouvoir et rétrograder `ROLE_ADMIN` dans l'admin : **oui**, avec les garde-fous (pas soi-même, jamais zéro administrateur).
3. Suppression d'un produit déjà commandé : **refusée** (dépublier) ; permise s'il n'a jamais été vendu.
4. Anonymisation d'un client par un administrateur : **oui** (refusée pour un administrateur et pour soi-même).
5. CRUD zones et tarifs de livraison : **non**, étape 11 bis.
6. Numéro de suivi ou email d'expédition : **non** à l'étape 11.
7. Modification du nom ou de l'email d'un client par l'admin : **non**.
