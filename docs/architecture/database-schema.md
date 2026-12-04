# Schéma de la base de données

Conception du modèle de données (étape 4 de `PLAN.md`). Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), complétée par [ADR 0002 — Adresses, TVA, frais de port, numérotation, RGPD](decisions/0002-adresses-tva-port-numerotation-rgpd.md).

État : le modèle de l'ADR 0001 est implémenté (migration `Version20261204095210`, appliquée, **à ne plus modifier**). Les ajouts de l'ADR 0002 (marqués **[0002]** ci-dessous) font l'objet d'une **nouvelle** migration (§6.2).

Cible : **Doctrine ORM 3.8 / DBAL 4.6**, **MariaDB 11.4** (`serverVersion=11.4.0-MariaDB`), PHP 8.5, Symfony 7.4, VichUploader 3.0.

---

## 1. Vue d'ensemble

```mermaid
erDiagram
    INSTRUMENT_FAMILY ||--o{ INSTRUMENT : "regroupe (RESTRICT)"
    INSTRUMENT_FAMILY |o--o{ MENU : "menu de famille (RESTRICT)"
    MENU ||--o{ MENU_ITEM : "contient (CASCADE)"
    INSTRUMENT_FAMILY |o--o{ MENU_ITEM : "cible (RESTRICT)"
    INSTRUMENT |o--o{ MENU_ITEM : "cible (RESTRICT)"
    INSTRUMENT |o--o{ PRODUCT : "lié à (SET NULL)"
    USER ||--o{ ORDERS : "passe (RESTRICT)"
    ORDERS ||--|{ ORDER_ITEM : "contient (CASCADE)"
    PRODUCT |o--o{ ORDER_ITEM : "référence (SET NULL)"
    USER ||--o{ ADDRESS : "carnet (CASCADE)"
    SHIPPING_ZONE ||--o{ SHIPPING_ZONE_COUNTRY : "couvre (CASCADE)"
    SHIPPING_ZONE ||--|{ SHIPPING_RATE : "tarifs (CASCADE)"

    INSTRUMENT_FAMILY {
        varchar150 slug PK
        varchar150 name
        longtext presentation
        varchar255 image_filename
        int position
        bool is_published
        datetime created_at
        datetime updated_at
    }
    INSTRUMENT {
        varchar150 slug PK
        varchar150 family_slug FK
        varchar150 name
        longtext presentation
        longtext history
        varchar255 image_filename
        int position
        bool is_published
        datetime created_at
        datetime updated_at
    }
    MENU {
        varchar150 slug PK
        varchar150 family_slug FK "nullable"
        varchar150 name
        int position
        bool is_published
    }
    MENU_ITEM {
        int id PK
        varchar150 menu_slug FK
        varchar100 label
        varchar150 family_slug FK "nullable"
        varchar150 instrument_slug FK "nullable"
        varchar255 url "nullable"
        int position
        bool is_published
    }
    PRODUCT {
        varchar150 slug PK
        varchar150 instrument_slug FK "nullable"
        varchar255 name
        longtext description
        int_unsigned price_excl_vat_in_cents "0002 renommée"
        smallint_unsigned vat_rate_basis_points "0002"
        int_unsigned stock
        varchar255 image_filename
        bool is_published
        datetime created_at
        datetime updated_at
    }
    USER {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password
        varchar100 first_name "0002"
        varchar100 last_name "0002"
        datetime anonymized_at "0002 nullable"
        datetime created_at
    }
    ADDRESS {
        binary16 id PK "UUIDv7 (0002)"
        binary16 user_id FK
        varchar50 label "nullable"
        varchar100 first_name
        varchar100 last_name
        varchar150 company "nullable"
        varchar255 line1
        varchar255 line2 "nullable"
        varchar20 postal_code
        varchar100 city
        char2 country_code "ISO 3166-1 alpha-2"
        varchar30 phone "nullable"
        datetime created_at
        datetime updated_at
    }
    ORDERS {
        binary16 id PK "UUIDv7"
        binary16 user_id FK
        varchar20 reference UK "0002 nullable"
        varchar32 status "OrderStatus"
        embedded shipping_address "0002 AddressSnapshot shipping_*"
        embedded billing_address "0002 AddressSnapshot billing_*"
        int_unsigned shipping_excl_vat_in_cents "0002 nullable"
        smallint_unsigned shipping_vat_rate_basis_points "0002 nullable"
        int_unsigned shipping_vat_in_cents "0002 nullable"
        int_unsigned total_excl_vat_in_cents "0002"
        int_unsigned total_vat_in_cents "0002"
        int_unsigned total_incl_vat_in_cents "0002 renommée"
        datetime addresses_anonymized_at "0002 nullable"
        datetime created_at
        datetime updated_at
    }
    ORDER_ITEM {
        int id PK
        binary16 order_id FK
        varchar150 product_slug FK "nullable"
        varchar255 product_name
        varchar255 product_image "nullable"
        int_unsigned unit_price_excl_vat_in_cents "0002 renommée"
        smallint_unsigned vat_rate_basis_points "0002"
        int_unsigned quantity
        int_unsigned line_total_excl_vat_in_cents "0002"
        int_unsigned line_vat_in_cents "0002"
        int_unsigned line_total_incl_vat_in_cents "0002"
    }
    SHIPPING_ZONE {
        int id PK "0002"
        varchar100 name UK
        int position
    }
    SHIPPING_ZONE_COUNTRY {
        char2 country_code PK "0002"
        int zone_id FK
    }
    SHIPPING_RATE {
        int id PK "0002"
        int zone_id FK
        int_unsigned min_items_total_excl_vat_in_cents
        int_unsigned price_excl_vat_in_cents
    }
    ORDER_REFERENCE_SEQUENCE {
        smallint_unsigned year PK "0002"
        int_unsigned last_value
    }
```

---

## 2. Conventions communes

### 2.1 Clés primaires « slug » (`InstrumentFamily`, `Instrument`, `Menu`, `Product`)

| Élément | Règle |
|---|---|
| Mapping | `#[ORM\Id] #[ORM\Column(length: 150)] private ?string $slug = null;` — **pas** de `#[ORM\GeneratedValue]` |
| Colonne | `slug VARCHAR(150) NOT NULL`, clé primaire (donc unique) |
| Validation | `NotBlank`, `Length(max: 150)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')` (minuscules ASCII, chiffres, tirets simples), `#[UniqueEntity('slug')]` sur la classe |
| Non-modifiable | `setSlug(string $slug): static` **à usage unique** : lève une `\LogicException` si `$this->slug` est déjà renseigné avec une valeur différente. Aucune autre écriture. |
| Saisie dans EasyAdmin | `SlugField::new('slug')->setTargetFieldName('name')` affiché **uniquement à la création** (`onlyWhenCreating()`) ; à l'édition, `TextField::new('slug')->setDisabled()` (lecture seule, le setter n'est pas appelé) |
| Génération côté code (factories Foundry, services) | `SluggerInterface::slug($name)->lower()->toString()` |
| Clés étrangères | Les colonnes de jointure sont des `VARCHAR(150)` (`family_slug`, `instrument_slug`, `menu_slug`, `product_slug`), via `#[ORM\JoinColumn(name: 'family_slug', referencedColumnName: 'slug', ...)]` |

Pourquoi ni `readonly` ni argument de constructeur : voir ADR 0001 §2.

### 2.2 Clés primaires UUIDv7 (`User`, `Order`)

| Élément | Règle |
|---|---|
| Mapping | `#[ORM\Id] #[ORM\Column(type: UuidType::NAME, unique: true)] private Uuid $id;` (`Symfony\Bridge\Doctrine\Types\UuidType`, `Symfony\Component\Uid\Uuid`) |
| Génération | **Dans le constructeur** : `$this->id = Uuid::v7();` (pas de générateur Doctrine) — l'identifiant existe avant le `flush()` (redirections, référence de paiement) |
| Type SQL obtenu | **`BINARY(16)`** sur MariaDB 11.4 (voir §5) |
| Requêtes | Paramètres typés : `->setParameter('id', $uuid, UuidType::NAME)` (ou `$uuid->toBinary()`). `find()` et `#[MapEntity]` convertissent automatiquement une chaîne RFC 4122. |
| Routes | `requirements: ['id' => Requirement::UUID_V7]` |
| Accès | Un UUID n'est pas une autorisation : `OrderVoter` obligatoire (étape 9). |

### 2.3 Clés primaires techniques (`MenuItem`, `OrderItem`)

`#[ORM\Id] #[ORM\GeneratedValue] #[ORM\Column] private ?int $id = null;` → `INT AUTO_INCREMENT`. Justification : ADR 0001 §4.

### 2.4 Horodatage

- `createdAt` : `datetime_immutable`, `NOT NULL`, initialisé dans le constructeur.
- `updatedAt` : `datetime_immutable`, `NOT NULL`, initialisé dans le constructeur, mis à jour par `#[ORM\PreUpdate]` (classe en `#[ORM\HasLifecycleCallbacks]`) **et** par le setter `setImageFile()` des entités Vich (indispensable : sans changement d'un champ mappé, Doctrine ne déclenche pas l'upload).

### 2.5 Images (VichUploader 3)

Pour `InstrumentFamily`, `Instrument`, `Product` :

| Propriété | Mapping |
|---|---|
| `imageFilename` | `#[ORM\Column(length: 255, nullable: true)] private ?string $imageFilename = null;` → `VARCHAR(255) NULL`. Jamais de BLOB. |
| `imageFile` | **Non mappée Doctrine** : `#[Vich\UploadableField(mapping: '<mapping>', fileNameProperty: 'imageFilename')] private ?File $imageFile = null;` + `#[Assert\Image(maxSize: '5M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])]` (pas de SVG : risque XSS) |
| Classe | `#[Vich\Uploadable]` (`use Vich\UploaderBundle\Mapping\Attribute as Vich;` — espace de noms `Attribute` de Vich 3) |
| `setImageFile(?File $file)` | Affecte le fichier et, si `$file !== null`, `$this->updatedAt = new \DateTimeImmutable();` |

Configuration à écrire dans `config/packages/vich_uploader.yaml` :

```yaml
vich_uploader:
    db_driver: orm
    mappings:
        products:
            uri_prefix: /uploads/products
            upload_destination: '%kernel.project_dir%/public/uploads/products'
            namer: Vich\UploaderBundle\Naming\SmartUniqueNamer
            # Les fichiers restent sur le disque : OrderItem.productImage (snapshot) y fait référence.
            delete_on_update: false
            delete_on_remove: false
        families:
            uri_prefix: /uploads/families
            upload_destination: '%kernel.project_dir%/public/uploads/families'
            namer: Vich\UploaderBundle\Naming\SmartUniqueNamer
        instruments:
            uri_prefix: /uploads/instruments
            upload_destination: '%kernel.project_dir%/public/uploads/instruments'
            namer: Vich\UploaderBundle\Naming\SmartUniqueNamer
```

### 2.6 Montants, quantités, stocks

- Type PHP `int`, type Doctrine `integer` avec `options: ['unsigned' => true]` → `INT UNSIGNED`. **Aucun `float`, aucun `decimal`.**
- Suffixe `InCents` obligatoire dans le nom de toute propriété monétaire.
- Devise implicite unique : EUR (voir « Points ouverts »).

### 2.7 Textes riches

`presentation`, `history`, `description` : type `text` (→ `LONGTEXT` sur MariaDB), HTML saisi dans EasyAdmin, **affiché uniquement via `|sanitize_html('app.rich_text')`**. Aucun nettoyage à l'écriture (on garde la saisie brute, on nettoie à l'affichage).

---

## 3. Entités

### 3.1 `App\Entity\InstrumentFamily` — table `instrument_family`

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `slug` | `string(150)` | PK | non | — | cf. §2.1 |
| `name` | `string(150)` | `name` | non | — | `NotBlank`, `Length(max: 150)` |
| `presentation` | `text` | `presentation` | oui | `null` | — |
| `imageFilename` | `string(255)` | `image_filename` | oui | `null` | — |
| `imageFile` | *non mappé* (Vich `families`) | — | — | — | `Image` (§2.5) |
| `position` | `integer` | `position` | non | `0` | `PositiveOrZero` |
| `isPublished` | `boolean` | `is_published` | non | `false` | — |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |
| `instruments` | `OneToMany` → `Instrument` (`mappedBy: 'family'`) | — | — | `ArrayCollection` | — |

- Relation `instruments` : côté **inverse**, `#[ORM\OrderBy(['position' => 'ASC'])]`, **ni cascade remove ni orphanRemoval** (la suppression d'une famille non vide est refusée par la base).
- Index : `#[ORM\Index(name: 'idx_family_published_position', columns: ['is_published', 'position'])]`.
- `__toString()` → `name` (listes EasyAdmin).

### 3.2 `App\Entity\Instrument` — table `instrument`

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `slug` | `string(150)` | PK | non | — | cf. §2.1 |
| `family` | `ManyToOne` → `InstrumentFamily` (`inversedBy: 'instruments'`) | `family_slug` | **non** | — | `NotNull` |
| `name` | `string(150)` | `name` | non | — | `NotBlank`, `Length(max: 150)` |
| `presentation` | `text` | `presentation` | oui | `null` | — |
| `history` | `text` | `history` | oui | `null` | — |
| `imageFilename` | `string(255)` | `image_filename` | oui | `null` | — |
| `imageFile` | *non mappé* (Vich `instruments`) | — | — | — | `Image` |
| `position` | `integer` | `position` | non | `0` | `PositiveOrZero` |
| `isPublished` | `boolean` | `is_published` | non | `false` | — |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |
| `products` | `OneToMany` → `Product` (`mappedBy: 'instrument'`) | — | — | `ArrayCollection` | — |

- `family` : côté **propriétaire**, `#[ORM\JoinColumn(name: 'family_slug', referencedColumnName: 'slug', nullable: false, onDelete: 'RESTRICT')]`.
- `products` : côté inverse, pas de cascade.
- Index : `idx_instrument_family_position (family_slug, position)`, `idx_instrument_published (is_published)`.
- Règle d'affichage (étape 6, pas de contrainte en base) : un instrument publié dans une famille non publiée renvoie une 404.

### 3.3 `App\Entity\Menu` — table `menu`

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `slug` | `string(150)` | PK | non | — | cf. §2.1 (ex. `principal`, `famille-cordes`) |
| `name` | `string(150)` | `name` | non | — | `NotBlank`, `Length(max: 150)` |
| `family` | `ManyToOne` → `InstrumentFamily` | `family_slug` | oui | `null` | — |
| `position` | `integer` | `position` | non | `0` | `PositiveOrZero` |
| `isPublished` | `boolean` | `is_published` | non | `false` | — |
| `items` | `OneToMany` → `MenuItem` (`mappedBy: 'menu'`) | — | — | `ArrayCollection` | `Valid` |

- `family` : propriétaire, unidirectionnel, `JoinColumn(name: 'family_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'RESTRICT')`. Pas d'unicité : « au moins un menu par famille » (vérifié par un test fonctionnel à l'étape 6, pas par la base).
- `items` : `cascade: ['persist', 'remove']`, `orphanRemoval: true`, `#[ORM\OrderBy(['position' => 'ASC'])]` ; méthodes `addItem()` / `removeItem()` qui maintiennent les deux côtés (requis par `CollectionField` d'EasyAdmin avec `useEntryCrudForm()`).
- Pas de timestamps (pas d'image, pas de besoin identifié).

### 3.4 `App\Entity\MenuItem` — table `menu_item`

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `integer` auto | PK | non | — | — |
| `menu` | `ManyToOne` → `Menu` (`inversedBy: 'items'`) | `menu_slug` | non | — | `NotNull` |
| `label` | `string(100)` | `label` | non | — | `NotBlank`, `Length(max: 100)` |
| `targetFamily` | `ManyToOne` → `InstrumentFamily` | `family_slug` | oui | `null` | Callback |
| `targetInstrument` | `ManyToOne` → `Instrument` | `instrument_slug` | oui | `null` | Callback |
| `url` | `string(255)` | `url` | oui | `null` | `Length(max: 255)` + Callback |
| `position` | `integer` | `position` | non | `0` | `PositiveOrZero` |
| `isPublished` | `boolean` | `is_published` | non | `true` | — |

- `menu` : `JoinColumn(name: 'menu_slug', referencedColumnName: 'slug', nullable: false, onDelete: 'CASCADE')`.
- `targetFamily` / `targetInstrument` : unidirectionnels, `onDelete: 'RESTRICT'` (EasyAdmin intercepte `ForeignKeyConstraintViolationException` et affiche un message au lieu d'une erreur 500).
- **Cible polymorphe — « exactement une »**, double garde :
  1. **Validation** `#[Assert\Callback]` `validateTarget()` : exactement une des trois cibles non nulle (violation sur `targetFamily`) ; si `url` est renseignée, elle doit soit commencer par `/` sans commencer par `//` (chemin interne), soit être une URL absolue `http` / `https` valide (`Assert\Url(protocols: ['http', 'https'], requireTld: true)` appliquée via le validateur dans le callback). Tout autre schéma (`javascript:`, `data:`…) est refusé.
  2. **Contrainte SQL** ajoutée **à la main** dans la migration (Doctrine ne gère pas les `CHECK`) :
     ```sql
     ALTER TABLE menu_item ADD CONSTRAINT chk_menu_item_single_target
       CHECK ((family_slug IS NOT NULL) + (instrument_slug IS NOT NULL) + (url IS NOT NULL) = 1);
     ```
     DBAL n'introspecte pas les `CHECK` : les `make:migration` suivants ne tenteront pas de la supprimer. Le `down()` doit la supprimer (`DROP CONSTRAINT chk_menu_item_single_target`).
- Méthode utilitaire (pas de colonne) : `getTargetType(): string` (`family` | `instrument` | `url`) pour le composant Twig.
- Règle d'affichage (étape 6) : entrée masquée si `isPublished = false` ou si sa cible famille / instrument n'est pas publiée.
- Index : `idx_menu_item_menu_position (menu_slug, position)` ; les FK `family_slug` / `instrument_slug` reçoivent leur index automatique.

### 3.5 `App\Entity\Product` — table `product`

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `slug` | `string(150)` | PK | non | — | cf. §2.1 |
| `instrument` | `ManyToOne` → `Instrument` (`inversedBy: 'products'`) | `instrument_slug` | oui | `null` | — |
| `name` | `string(255)` | `name` | non | — | `NotBlank`, `Length(max: 255)` |
| `description` | `text` | `description` | oui | `null` | — |
| `priceInCents` | `integer`, `unsigned` | `price_in_cents` | non | — | `NotNull`, `Positive` |
| `stock` | `integer`, `unsigned` | `stock` | non | `0` | `PositiveOrZero` |
| `imageFilename` | `string(255)` | `image_filename` | oui | `null` | — |
| `imageFile` | *non mappé* (Vich `products`) | — | — | — | `Image` |
| `isPublished` | `boolean` | `is_published` | non | `false` | — |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |

- `instrument` : propriétaire, `JoinColumn(name: 'instrument_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'SET NULL')` — supprimer un instrument ne retire pas un produit de la vente.
- Index : `idx_product_published (is_published)`.
- Stock (étape 10) : la décrémentation se fait par une requête atomique `UPDATE product SET stock = stock - :q WHERE slug = :s AND stock >= :q` (0 ligne modifiée = rupture) ; `UNSIGNED` empêche de toute façon un stock négatif.

### 3.6 `App\Entity\User` — table `user`

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface`.

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `uuid` | PK `BINARY(16)` | non | `Uuid::v7()` (constructeur) | — |
| `email` | `string(180)`, `unique: true` | `email` | non | — | `NotBlank`, `Email`, `Length(max: 180)`, `#[UniqueEntity('email')]` |
| `roles` | `json` | `roles` | non | `[]` | — |
| `password` | `string(255)` | `password` | non | — | (hash ; la validation porte sur le mot de passe en clair à l'étape 7) |
| `createdAt` | `datetime_immutable` | `created_at` | non | constructeur | — |
| `orders` | `OneToMany` → `Order` (`mappedBy: 'user'`) | — | — | `ArrayCollection` | — |

- `getUserIdentifier()` → `email` ; `getRoles()` ajoute toujours `ROLE_USER` ; `setEmail()` met l'adresse en minuscules (la collation `utf8mb4_*_ci` rend de toute façon l'index unique insensible à la casse).
- `orders` : inverse, pas de cascade.
- Le fournisseur `users_in_memory` de `security.yaml` sera remplacé par un fournisseur `entity` (propriété `email`) à l'étape 7, pas avant.

### 3.7 `App\Entity\Order` — table `orders`

`order` est un mot réservé SQL : `#[ORM\Table(name: 'orders')]`.

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `uuid` | PK `BINARY(16)` | non | `Uuid::v7()` (constructeur) | — |
| `user` | `ManyToOne` → `User` (`inversedBy: 'orders'`) | `user_id` | non | — | `NotNull` |
| `status` | `string(32)`, `enumType: OrderStatus::class` | `status` | non | `OrderStatus::Cart` (constructeur) | — |
| `totalInCents` | `integer`, `unsigned` | `total_in_cents` | non | `0` | `PositiveOrZero` |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |
| `items` | `OneToMany` → `OrderItem` (`mappedBy: 'order'`) | — | — | `ArrayCollection` | `Valid`, `Count(min: 1)` |

- `user` : propriétaire, `JoinColumn(nullable: false, onDelete: 'RESTRICT')` — un client ayant des commandes ne peut pas être supprimé (historique comptable ; anonymisation RGPD : point ouvert).
- `items` : `cascade: ['persist']`, **pas** d'`orphanRemoval` ni de `removeItem()` (lignes immuables). La FK côté `OrderItem` est en `ON DELETE CASCADE`.
- **Statut / workflow** :
  - `getStatus(): OrderStatus` et `setStatus(OrderStatus $status, array $context = []): void` (signature exigée par le `MethodMarkingStore`, qui convertit la place via `OrderStatus::from()`).
  - `setStatus()` est **réservé au marking store** du workflow `order_process` : PHPDoc `@internal`, aucun appel ailleurs dans `src/` (contrôle par `verificateur` : `grep -rn "setStatus(" src/` ne doit renvoyer que la déclaration). Les changements d'état passent exclusivement par `WorkflowInterface::apply()`.
  - Configuration à créer dans `config/packages/workflow.yaml` (étape 9, transitions détaillées alors) : `type: state_machine`, `marking_store: { type: method, property: status }`, `supports: [App\Entity\Order]`, `initial_marking: cart`, places = valeurs de l'enum.
- `addItem(OrderItem $item)` : autorisé uniquement si `status === OrderStatus::Cart` (sinon `\LogicException`), recalcule `totalInCents` (somme de `unitPriceInCents × quantity`).
- Index : `idx_orders_user_created (user_id, created_at)`, `idx_orders_status (status)`.

### 3.8 `App\Entity\OrderItem` — table `order_item`

Archive immuable : `#[ORM\Entity(readOnly: true)]`, toutes les valeurs passées au **constructeur**, propriétés `private readonly`, **aucun setter**.

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `integer` auto | PK | non | — | — |
| `order` | `ManyToOne` → `Order` (`inversedBy: 'items'`) | `order_id` | non | — | — |
| `product` | `ManyToOne` → `Product` | `product_slug` | **oui** | — | — |
| `productName` | `string(255)` | `product_name` | non | — | `NotBlank` |
| `productImage` | `string(255)` | `product_image` | oui | `null` | — |
| `unitPriceInCents` | `integer`, `unsigned` | `unit_price_in_cents` | non | — | `PositiveOrZero` |
| `quantity` | `integer`, `unsigned` | `quantity` | non | — | `Positive` |

- `order` : `JoinColumn(nullable: false, onDelete: 'CASCADE')`.
- `product` : unidirectionnel, `JoinColumn(name: 'product_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'SET NULL')` — lien de traçabilité (stock, lien vers la fiche) ; **jamais** utilisé pour l'affichage de la commande, qui lit uniquement les champs snapshot.
- Fabrique recommandée : `OrderItem::fromProduct(Order $order, Product $product, int $quantity): self` qui copie `name`, `imageFilename`, `priceInCents`.
- `productImage` contient le nom de fichier dans le mapping Vich `products` (d'où `delete_on_update: false` / `delete_on_remove: false`, §2.5).
- Méthode `getLineTotalInCents(): int` (calculée, non stockée).

### 3.9 `App\Enum\OrderStatus`

`enum OrderStatus: string` — `Cart = 'cart'`, `PendingPayment = 'pending_payment'`, `Paid = 'paid'`, `Shipped = 'shipped'`, `Cancelled = 'cancelled'`, `Refunded = 'refunded'`. Méthode `label(): string` (libellé français pour EasyAdmin / Twig) facultative. Colonne `VARCHAR(32)`.

---

## 4. Contraintes SQL ajoutées à la main

Doctrine ne génère pas de `CHECK` : ajout manuel dans la migration initiale, `up()` et `down()`.

| Table | Contrainte |
|---|---|
| `menu_item` | `chk_menu_item_single_target` (§3.4) |

Les bornes des montants, stocks et quantités sont assurées par `UNSIGNED` (introspecté par DBAL, donc sans dérive de schéma) et par la validation ; pas de `CHECK` supplémentaire.

---

## 5. UUID sur MariaDB 11.4 — décision

Vérifié dans `vendor/` (DBAL 4.6.0, symfony/doctrine-bridge 7.4) :

- Pour `11.4.0-MariaDB`, DBAL sélectionne `MariaDB1010Platform` (le type natif n'est envisagé qu'à partir des plateformes 11.7 / 12.3, et aucune plateforme MariaDB ne surcharge `getGuidTypeDeclarationSQL()`).
- Le type `uuid` de Symfony (`AbstractUidType`) teste `PlatformHelper::hasNativeGuidType()` : faux ici, donc la colonne est **`BINARY(16)`** et les valeurs sont écrites via `Uuid::toBinary()`.
- **Décision** : `UuidType::NAME` → `BINARY(16)`. On n'utilise ni le type MariaDB natif `UUID` (non géré par DBAL 4.6 pour cette version), ni `guid` / `CHAR(36)` (36 octets au lieu de 16, index plus lourd).
- Conséquences : les identifiants sont illisibles tels quels dans phpMyAdmin (MariaDB n'a pas `BIN_TO_UUID()` : afficher via `HEX(id)` ou passer par l'application) ; toute requête DQL / QueryBuilder doit typer ses paramètres (`UuidType::NAME`). L'ordre temporel des UUIDv7 conserve la localité de l'index InnoDB.
- À réexaminer en cas de montée vers MariaDB ≥ 11.7 : un changement de plateforme DBAL pourrait modifier le type déclaré et générer une migration de conversion.

---

## 6. Plan d'implémentation (pour `dev-symfony`, puis `migrations`)

1. `src/Enum/OrderStatus.php`.
2. Entités et repositories (`src/Entity/*`, `src/Repository/*Repository.php`, `ServiceEntityRepository`) dans l'ordre : `InstrumentFamily`, `Instrument`, `Menu`, `MenuItem`, `Product`, `User`, `Order`, `OrderItem`. `declare(strict_types=1);` partout, attributs PHP uniquement.
3. `config/packages/vich_uploader.yaml` : les trois mappings (§2.5). Ne **pas** toucher à `workflow.yaml` ni `security.yaml` à cette étape (étapes 9 et 7).
4. `make:migration`, relecture, ajout manuel du `CHECK` (§4) dans `up()` / `down()`, puis `doctrine:migrations:migrate -n`. Jamais `schema:update --force`.
5. Vérifications : `doctrine:schema:validate` (mapping OK ; la base doit être synchronisée hormis le `CHECK`, invisible pour DBAL), `lint:container`, `debug:config vich_uploader`.

## 7. Tests à écrire (agent `testeur`)

- **Unitaires** (`tests/Unit/Entity/`) :
  - `setSlug()` : premier appel accepté, second appel avec une autre valeur → `LogicException`, même valeur → accepté (pour les 4 entités à slug).
  - `User` / `Order` : un `id` UUID v7 existe dès la construction ; `Order` démarre en `OrderStatus::Cart`.
  - `Order::addItem()` : recalcul de `totalInCents` ; refus hors statut `cart`.
  - `OrderItem::fromProduct()` : copie du nom, de l'image et du prix ; modifier ensuite le `Product` ne change pas l'`OrderItem`.
  - `getRoles()` contient toujours `ROLE_USER`.
- **Validation** (`KernelTestCase`, validateur réel) :
  - `MenuItem` : 0 cible, 2 cibles, 3 cibles → violation ; 1 cible → valide ; `url` en `javascript:alert(1)` ou `//exemple.org` → violation ; `/panier` et `https://exemple.org` → valides.
  - Slug invalide (`Cordes`, `cordes--anciennes`, `cordes_`) → violation ; slug dupliqué → violation `UniqueEntity`.
  - `Product` : `priceInCents = 0` → violation.
- **Intégration base** (`KernelTestCase` + Foundry `ResetDatabase`, base de test créée **par les migrations** pour embarquer le `CHECK`) :
  - suppression d'une famille ayant des instruments → `ForeignKeyConstraintViolationException` ;
  - suppression d'un instrument lié à un produit → `product.instrument_slug` passe à `NULL` ;
  - suppression d'un produit commandé → `order_item.product_slug` à `NULL`, snapshot intact ;
  - suppression d'un menu → ses `menu_item` disparaissent ;
  - insertion SQL brute d'un `menu_item` à deux cibles → rejet par le `CHECK` ;
  - aller-retour d'un `Order` : `find()` par UUID (objet et chaîne RFC 4122), statut relu comme `OrderStatus`.

## 8. Points ouverts (non tranchés, à décider avant les étapes concernées)

- **Adresses** de livraison / facturation (sur `User`, sur `Order` en snapshot, ou les deux) — étape 9.
- **TVA, prix HT / TTC, frais de port** : le modèle ne stocke qu'un `priceInCents` (supposé TTC) et un `totalInCents` — à confirmer avant l'étape 9.
- **Devise** : EUR unique implicite ; multi-devises non prévu.
- **Commande sans compte** (invité) : le schéma impose `Order.user` non nul.
- **Numéro de commande lisible** (pour les emails / le service client) en plus de l'UUID.
- **Référence de paiement** (`paymentReference` sur `Order`) : à ajouter à l'étape 10 avec `PaymentGatewayInterface`.
- **Anonymisation RGPD** d'un client ayant des commandes (la FK `RESTRICT` empêche sa suppression).
- **Traduction** (anglais, espagnol, portugais) : les slugs-clés primaires restent la forme française canonique ; des slugs traduits demanderont des entités de traduction séparées.
- **Nettoyage des images produits orphelines** (conservées volontairement, §2.5).
