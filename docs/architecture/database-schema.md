# Schéma de la base de données

Conception du modèle de données (étape 4 de `PLAN.md`). Décisions structurantes : [ADR 0001 — Modèle de données](decisions/0001-modele-de-donnees.md), complétée par [ADR 0002 — Adresses, TVA, frais de port, numérotation, RGPD](decisions/0002-adresses-tva-port-numerotation-rgpd.md).

État : le modèle de l'ADR 0001 est implémenté (migration `Version20261204095210`, appliquée, **à ne plus modifier**). Les ajouts de l'ADR 0002 (marqués **[0002]** ci-dessous) font l'objet d'une **nouvelle** migration (§8.2).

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
    ORDERS ||--o{ ORDER_SHIPPING_VAT_SHARE : "ventilation TVA du port (CASCADE)"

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
    ORDER_SHIPPING_VAT_SHARE {
        int id PK "0002"
        binary16 order_id FK
        smallint_unsigned vat_rate_basis_points
        int_unsigned shipping_excl_vat_in_cents
        int_unsigned vat_in_cents
    }
    ORDER_SEQUENCE {
        smallint_unsigned year PK "0002"
        int_unsigned last_number
    }
```

Hors ORM : la table `messenger_messages` (transport `async`, `doctrine://default`) sert de file d'attente des emails. Elle est créée par la migration `Version20261204095210` ; les emails y sont insérés dans la transaction de `pay` (ADR 0004).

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

### 2.2 Clés primaires UUIDv7 (`User`, `Order`, `Address` [0002])

| Élément | Règle |
|---|---|
| Mapping | `#[ORM\Id] #[ORM\Column(type: UuidType::NAME, unique: true)] private Uuid $id;` (`Symfony\Bridge\Doctrine\Types\UuidType`, `Symfony\Component\Uid\Uuid`) |
| Génération | **Dans le constructeur** : `$this->id = Uuid::v7();` (pas de générateur Doctrine) — l'identifiant existe avant le `flush()` (redirections, référence de paiement) |
| Type SQL obtenu | **`BINARY(16)`** sur MariaDB 11.4 (voir §5) |
| Requêtes | Paramètres typés : `->setParameter('id', $uuid, UuidType::NAME)` (ou `$uuid->toBinary()`). `find()` et `#[MapEntity]` convertissent automatiquement une chaîne RFC 4122. |
| Routes | `requirements: ['id' => Requirement::UUID_V7]` |
| Accès | Un UUID n'est pas une autorisation : `OrderVoter` (étape 9) et `AddressVoter` (propriétaire uniquement) obligatoires. |

### 2.3 Clés primaires techniques (`MenuItem`, `OrderItem`, et [0002] `ShippingZone`, `ShippingRate`, `OrderShippingVatShare`)

`#[ORM\Id] #[ORM\GeneratedValue] #[ORM\Column] private ?int $id = null;` → `INT AUTO_INCREMENT`. Justification : ADR 0001 §4 (jamais exposés dans une URL publique ; accès via leur parent ou l'admin). Deux exceptions à clé naturelle [0002] : `ShippingZoneCountry` (code pays ISO, `CHAR(2)`) et `OrderSequence` (année, `SMALLINT UNSIGNED`).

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
- Suffixe `InCents` obligatoire dans le nom de toute propriété monétaire ; **[0002]** préciser `ExclVat` (HT), `Vat` (montant de TVA) ou `InclVat` (TTC) dans le nom de tout montant d'une chaîne de facturation.
- Devise implicite unique : EUR (voir « Points ouverts »).

### 2.6 bis TVA, arrondis et frais de port [0002]

- **Prix saisis HT.** Taux de TVA stocké en **points de base** (`int`) : `600` = 6 %, `2100` = 21 % ; colonne `SMALLINT UNSIGNED`. Jamais de `float`.
- **Calcul unique**, dans une classe pure sans dépendance `App\Pricing\Vat` (méthodes statiques, utilisables par les entités et les services) :
  - `Vat::amount(int $amountExclVatInCents, int $rateBasisPoints): int` = `intdiv($amountExclVatInCents * $rateBasisPoints + 5000, 10000)` → arrondi **au centime, demi supérieur** (montants toujours ≥ 0). Exemple : 1 999 × 2 100 = 4 197 900 ; (4 197 900 + 5 000) div 10 000 = **420**.
  - `Vat::splitShipping(int $shippingExclVatInCents, array $baseExclVatByRate): array` (voir ci-dessous).
- **Arrondi par ligne** (décision utilisateur) :
  1. HT ligne = HT unitaire × quantité (exact, entier) ;
  2. TVA ligne = `Vat::amount(HT ligne, taux)` ;
  3. TTC ligne = HT ligne + TVA ligne ;
  4. totaux de la commande = **sommes** des lignes (et des parts de port), jamais recalculés sur le total.
  Conséquence acceptée : le TTC d'une ligne de quantité *n* peut différer de *n* × le TTC unitaire affiché d'au plus ⌊*n*/2⌋ centimes ; le panier (`CartLiveComponent`) utilise les mêmes fonctions, donc panier et commande affichent toujours les mêmes montants.
- **TVA sur les frais de port : oui, au taux du panier** (décision utilisateur). Le port HT `S` est ventilé entre les taux présents, au **prorata du HT** de chaque taux :
  1. pour chaque taux *r* de base HT `B_r` (somme des HT lignes à ce taux), `B = Σ B_r` : part entière `P_r = intdiv(S × B_r, B)`, reste `R_r = (S × B_r) mod B` ;
  2. centimes résiduels `S − Σ P_r` (toujours < nombre de taux) attribués **un par un** aux taux de plus grand reste `R_r` ; en cas d'égalité, au **taux le plus élevé** (choix prudent : jamais moins de TVA collectée) ;
  3. TVA de chaque part = `Vat::amount(P_r, r)` ; TVA du port = somme des TVA des parts.
  Garanties : `Σ parts = S` exactement ; un seul taux → une seule part égale à `S`. Si `S = 0`, aucune part n'est enregistrée. `B > 0` est garanti (un produit a un prix strictement positif et une commande au moins une ligne).
  Stockage : une ligne `OrderShippingVatShare` par taux (§3.12) + totaux du port sur `Order` (§3.7).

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
| `priceExclVatInCents` **[0002, renommé depuis `priceInCents`]** | `integer`, `unsigned` | `price_excl_vat_in_cents` | non | — | `NotNull`, `Positive` |
| `vatRateBasisPoints` **[0002]** | `smallint`, `unsigned` | `vat_rate_basis_points` | non | `2100` (`options: ['unsigned' => true, 'default' => 2100]`) | `Choice(choices: [0, 600, 1200, 2100])` (taux belges) |
| `stock` | `integer`, `unsigned` | `stock` | non | `0` | `PositiveOrZero` |
| `imageFilename` | `string(255)` | `image_filename` | oui | `null` | — |
| `imageFile` | *non mappé* (Vich `products`) | — | — | — | `Image` |
| `isPublished` | `boolean` | `is_published` | non | `false` | — |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |

- `instrument` : propriétaire, `JoinColumn(name: 'instrument_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'SET NULL')` — supprimer un instrument ne retire pas un produit de la vente.
- **[0002]** Méthodes calculées (non stockées) : `getUnitVatInCents()` = `Vat::amount(priceExclVat, taux)` et `getPriceInclVatInCents()` (prix TTC affiché au catalogue, pour une quantité de 1). Dans EasyAdmin : `MoneyField` « Prix HT » (`storedAsCents`), champ « Taux de TVA » en `ChoiceField` (0 %, 6 %, 12 %, 21 %), TTC affiché en lecture seule.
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
| `firstName` **[0002]** | `string(100)` | `first_name` | non | — | `NotBlank`, `Length(max: 100)` |
| `lastName` **[0002]** | `string(100)` | `last_name` | non | — | `NotBlank`, `Length(max: 100)` |
| `anonymizedAt` **[0002]** | `datetime_immutable` | `anonymized_at` | oui | `null` | — |
| `createdAt` | `datetime_immutable` | `created_at` | non | constructeur | — |
| `orders` | `OneToMany` → `Order` (`mappedBy: 'user'`) | — | — | `ArrayCollection` | — |
| `addresses` **[0002]** | `OneToMany` → `Address` (`mappedBy: 'user'`) | — | — | `ArrayCollection` | `Count(max: 10)` |

- `getUserIdentifier()` → `email` ; `getRoles()` ajoute toujours `ROLE_USER` ; `setEmail()` met l'adresse en minuscules (la collation `utf8mb4_*_ci` rend de toute façon l'index unique insensible à la casse).
- `orders` : inverse, pas de cascade. La FK `orders.user_id` reste en `RESTRICT` : un compte n'est **jamais supprimé physiquement**, il est anonymisé (§7).
- **[0002]** `addresses` : `cascade: ['persist', 'remove']`, `orphanRemoval: true` ; `addAddress()` / `removeAddress()`.
- **[0002]** `anonymize(string $placeholderEmail, string $unusablePassword): void` : voir §7 ; `isAnonymized(): bool`.
- Le fournisseur `users_in_memory` de `security.yaml` sera remplacé par un fournisseur `entity` (propriété `email`) à l'étape 7 ; un `UserChecker` y refusera la connexion d'un compte anonymisé.

### 3.7 `App\Entity\Order` — table `orders`

`order` est un mot réservé SQL : `#[ORM\Table(name: 'orders')]`.

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `uuid` | PK `BINARY(16)` | non | `Uuid::v7()` (constructeur) | — |
| `user` | `ManyToOne` → `User` (`inversedBy: 'orders'`) | `user_id` | non | — | `NotNull` |
| `reference` **[0002]** | `string(20)`, `unique: true` | `reference` | oui (tant que `cart`) | `null` | `Regex('/^CMD-\d{4}-\d{6,}$/')` |
| `status` | `string(32)`, `enumType: OrderStatus::class` | `status` | non | `OrderStatus::Cart` (constructeur) | — |
| `shippingAddress` **[0002]** | `Embedded(class: AddressSnapshot::class, columnPrefix: 'shipping_')` | `shipping_*` | non | constructeur | `Valid` |
| `billingAddress` **[0002]** | `Embedded(class: AddressSnapshot::class, columnPrefix: 'billing_')` | `billing_*` | non | constructeur | `Valid` |
| `shippingExclVatInCents` **[0002]** | `integer`, `unsigned` | `shipping_excl_vat_in_cents` | oui (non appliqué) | `null` | `PositiveOrZero` |
| `shippingVatInCents` **[0002]** | `integer`, `unsigned` | `shipping_vat_in_cents` | oui | `null` | `PositiveOrZero` |
| `totalExclVatInCents` **[0002]** | `integer`, `unsigned` | `total_excl_vat_in_cents` | non | `0` | `PositiveOrZero` |
| `totalVatInCents` **[0002]** | `integer`, `unsigned` | `total_vat_in_cents` | non | `0` | `PositiveOrZero` |
| `totalInclVatInCents` **[0002, renommé depuis `totalInCents`]** | `integer`, `unsigned` | `total_incl_vat_in_cents` | non | `0` | `PositiveOrZero` |
| `addressesAnonymizedAt` **[0002]** | `datetime_immutable` | `addresses_anonymized_at` | oui | `null` | — |
| `paymentGateway` **[0004]** | `string(20)` | `payment_gateway` | oui | `null` | — |
| `paymentReference` **[0004]** | `string(64)` | `payment_reference` | oui | `null` | — |
| `paidAt` **[0004]** | `datetime_immutable` | `paid_at` | oui | `null` | — |
| `carrier` **[0005]** | `string(20)`, `enumType: Carrier::class` (`App\Shipping\Carrier`) | `carrier` | oui | `null` | — |
| `trackingNumber` **[0005]** | `string(64)` | `tracking_number` | oui | `null` | — (format contrôlé par `ShipmentDetails`) |
| `shippedAt` **[0005]** | `datetime_immutable` | `shipped_at` | oui | `null` | — |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |
| `items` | `OneToMany` → `OrderItem` (`mappedBy: 'order'`) | — | — | `ArrayCollection` | `Valid`, `Count(min: 1)` |
| `shippingVatShares` **[0002]** | `OneToMany` → `OrderShippingVatShare` (`mappedBy: 'order'`) | — | — | `ArrayCollection` | — |

- `user` : propriétaire, `JoinColumn(nullable: false, onDelete: 'RESTRICT')`. **Commande sans compte : refusée** (décision utilisateur) — `user` reste obligatoire.
- `items` : `cascade: ['persist']`, **pas** d'`orphanRemoval` ni de `removeItem()` (lignes immuables). La FK côté `OrderItem` est en `ON DELETE CASCADE`.
- **[0002]** `shippingVatShares` : `cascade: ['persist']`, pas d'`orphanRemoval` ; FK côté part en `ON DELETE CASCADE`.
- **[0002] Constructeur** : `__construct(User $user, AddressSnapshot $shippingAddress, AddressSnapshot $billingAddress)` (le `setUser()` actuel disparaît). Une commande naît au checkout, quand le client a choisi ses adresses ; elle n'existe jamais sans adresses. Les propriétés embarquées ne sont **pas** `readonly` (seule `anonymizeAddresses()` peut les remplacer), mais n'ont aucun setter.
- **[0002] Construction des montants (uniquement au statut `cart`, sinon `\LogicException`)** :
  1. `addItem(OrderItem $item)` : refusé si le port est déjà appliqué (`shippingExclVatInCents !== null`) ; recalcule les totaux.
  2. `applyShipping(int $shippingExclVatInCents)` : une seule fois, après les lignes ; calcule la ventilation (`Vat::splitShipping()` sur les bases HT par taux des lignes, §2.6 bis), crée les `OrderShippingVatShare` (aucune si port = 0), renseigne `shippingExclVatInCents` et `shippingVatInCents` (somme des TVA des parts), recalcule les totaux.
  3. `recalculateTotals()` (privée) : `totalExclVat = Σ lineTotalExclVat + (shippingExclVat ?? 0)` ; `totalVat = Σ lineVat + (shippingVat ?? 0)` ; `totalInclVat = totalExclVat + totalVat`.
  4. `isReadyForCheckout(): bool` = au moins une ligne **et** port appliqué ; utilisé par la garde (`guard`) de la transition vers `pending_payment` (étape 9).
- **[0002]** `assignReference(string $reference): void` : une seule fois (sinon `\LogicException`), appelée uniquement par l'écouteur de numérotation (§6).
- **[0002]** `anonymizeAddresses(\DateTimeImmutable $at): void` : remplace les deux snapshots par `AddressSnapshot::anonymized($countryCode)` et renseigne `addressesAnonymizedAt` ; idempotente.
- **[0004] Paiement** : `payment_gateway` (`fake`, plus tard `stripe`), `payment_reference` (`FAKE-<ULID>` ; Stripe : `pi_…`) et `paid_at` sont renseignés ensemble, une seule fois, par `recordPayment(string $gateway, string $reference, \DateTimeImmutable $paidAt)`, réservée à `OrderPaymentRecorder` (`transition.pay`). `\LogicException` si le statut n'est pas `pending_payment` ou si `paidAt` est déjà renseigné ; aucun setter. Les données de paiement ne sont pas anonymisées par la RGPD (pièce comptable).
- **[0004] Migration** `Version20261205192409` : `abortIf` si une commande `paid`, `shipped` ou `refunded` existe sans date de paiement (données d'avant l'étape 10) ; recharger alors les fixtures (`doctrine:fixtures:load -n`) avant de migrer.
- **Statut / workflow** (inchangé) :
  - `getStatus(): OrderStatus` et `setStatus(OrderStatus $status, array $context = []): void` (signature exigée par le `MethodMarkingStore`, qui convertit la place via `OrderStatus::from()`).
  - `setStatus()` est **réservé au marking store** du workflow `order_process` : PHPDoc `@internal`, aucun appel ailleurs dans `src/` (contrôle par `verificateur` : `grep -rn "setStatus(" src/` ne doit renvoyer que la déclaration). Les changements d'état passent exclusivement par `WorkflowInterface::apply()`.
  - Configuration à créer dans `config/packages/workflow.yaml` (étape 9) : `type: state_machine`, `marking_store: { type: method, property: status }`, `supports: [App\Entity\Order]`, `initial_marking: cart`, places = valeurs de l'enum.
- **[0005] Expédition** : `carrier`, `tracking_number` et `shipped_at` sont renseignés ensemble, une seule fois, par `recordShipment(Carrier $carrier, string $trackingNumber, \DateTimeImmutable $shippedAt)`, réservée à `OrderShipmentRecorder` (`transition.ship`). `\LogicException` si `shippedAt` est déjà renseigné ; aucun setter. Le numéro est normalisé par `App\Shipping\ShipmentDetails` (majuscules, sans espaces, 4 à 40 caractères `[A-Z0-9-]`). Migration `Version20261206091128` : les commandes `shipped` déjà présentes reçoivent `shipped_at = updated_at`, `carrier = 'other'` et `tracking_number = 'NON-RENSEIGNE'`.
- Index : `idx_orders_user_created (user_id, created_at)`, `idx_orders_status (status)`, **[0002]** unique `uniq_orders_reference (reference)` (plusieurs `NULL` autorisés par MariaDB), `idx_orders_addresses_anonymized (addresses_anonymized_at, created_at)` (purge RGPD), **[0004]** unique `uniq_orders_payment (payment_gateway, payment_reference)` (une référence de passerelle ne sert qu'à une commande ; plusieurs `NULL` autorisés).

### 3.8 `App\Entity\OrderItem` — table `order_item`

Archive immuable : `#[ORM\Entity(readOnly: true)]`, toutes les valeurs passées au **constructeur**, propriétés `private readonly`, **aucun setter**.

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `integer` auto | PK | non | — | — |
| `order` | `ManyToOne` → `Order` (`inversedBy: 'items'`) | `order_id` | non | — | — |
| `product` | `ManyToOne` → `Product` | `product_slug` | **oui** | — | — |
| `productName` | `string(255)` | `product_name` | non | — | `NotBlank` |
| `productImage` | `string(255)` | `product_image` | oui | `null` | — |
| `unitPriceExclVatInCents` **[0002, renommé depuis `unitPriceInCents`]** | `integer`, `unsigned` | `unit_price_excl_vat_in_cents` | non | — | `PositiveOrZero` |
| `vatRateBasisPoints` **[0002]** | `smallint`, `unsigned` | `vat_rate_basis_points` | non | — | `Range(min: 0, max: 10000)` |
| `quantity` | `integer`, `unsigned` | `quantity` | non | — | `Positive` |
| `lineTotalExclVatInCents` **[0002]** | `integer`, `unsigned` | `line_total_excl_vat_in_cents` | non | calculé au constructeur | — |
| `lineVatInCents` **[0002]** | `integer`, `unsigned` | `line_vat_in_cents` | non | calculé au constructeur | — |
| `lineTotalInclVatInCents` **[0002]** | `integer`, `unsigned` | `line_total_incl_vat_in_cents` | non | calculé au constructeur | — |

- `order` : `JoinColumn(nullable: false, onDelete: 'CASCADE')`.
- `product` : unidirectionnel, `JoinColumn(name: 'product_slug', referencedColumnName: 'slug', nullable: true, onDelete: 'SET NULL')` — lien de traçabilité (stock, lien vers la fiche) ; **jamais** utilisé pour l'affichage de la commande, qui lit uniquement les champs snapshot.
- **[0002]** Le constructeur reçoit `unitPriceExclVatInCents`, `vatRateBasisPoints` et `quantity`, et **calcule et fige** les trois montants de ligne (§2.6 bis : HT ligne = HT unitaire × quantité ; TVA ligne = `Vat::amount()` ; TTC = HT + TVA). Les montants figés ne dépendent plus jamais d'une règle de calcul ultérieure.
- `OrderItem::fromProduct(Order $order, Product $product, int $quantity): self` copie `name`, `imageFilename`, **`priceExclVatInCents` et `vatRateBasisPoints`**.
- `productImage` contient le nom de fichier dans le mapping Vich `products` (d'où `delete_on_update: false` / `delete_on_remove: false`, §2.5).
- `getLineTotalInCents()` est remplacée par les trois getters de ligne.
- **Note CLAUDE.md §4.2** : le nom `unitPriceInCents` qui y figure devient `unitPriceExclVatInCents` (à mettre à jour par la session principale).

### 3.9 `App\Enum\OrderStatus`

`enum OrderStatus: string` — `Cart = 'cart'`, `PendingPayment = 'pending_payment'`, `Paid = 'paid'`, `Shipped = 'shipped'`, `Cancelled = 'cancelled'`, `Refunded = 'refunded'`. Méthode `label(): string` (libellé français pour EasyAdmin / Twig) facultative. Colonne `VARCHAR(32)`.

### 3.10 `App\Entity\Embeddable\AddressSnapshot` — `#[ORM\Embeddable]` [0002]

Valeur immuable copiée dans `Order` (préfixes `shipping_` et `billing_`) : propriétés `private readonly`, constructeur complet, aucun setter.

| Propriété | Type Doctrine | Colonne (sans préfixe) | Null | Validation |
|---|---|---|---|---|
| `firstName` | `string(100)` | `first_name` | non | `NotBlank`, `Length(max: 100)` |
| `lastName` | `string(100)` | `last_name` | non | `Length(max: 100)` (vide autorisé après anonymisation) |
| `company` | `string(150)` | `company` | oui | `Length(max: 150)` |
| `line1` | `string(255)` | `line1` | non | `Length(max: 255)` |
| `line2` | `string(255)` | `line2` | oui | `Length(max: 255)` |
| `postalCode` | `string(20)` | `postal_code` | non | `Length(max: 20)` |
| `city` | `string(100)` | `city` | non | `Length(max: 100)` |
| `countryCode` | `string(2)`, `options: ['fixed' => true]` → `CHAR(2)` | `country_code` | non | `Country` (ISO 3166-1 alpha-2) |
| `phone` | `string(30)` | `phone` | oui | `Length(max: 30)` |

- Fabriques : `AddressSnapshot::fromAddress(Address $address): self` et `AddressSnapshot::anonymized(string $countryCode): self` (prénom `Anonyme`, autres champs vides ou `null`, **pays conservé** : donnée non personnelle utile aux statistiques et à la TVA).
- Les contraintes `NotBlank` d'origine (rue, code postal, ville) sont portées par `Address` (saisie) ; le snapshot n'impose que les longueurs, pour accepter la version anonymisée.
- Emplacement : `src/Entity/Embeddable/` (couvert par le mapping `App` de `doctrine.yaml`, préfixe `App\Entity`).

### 3.11 `App\Entity\Address` — table `address` [0002]

Carnet d'adresses réutilisables d'un client.

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `uuid` | PK `BINARY(16)` | non | `Uuid::v7()` (constructeur) | — |
| `user` | `ManyToOne` → `User` (`inversedBy: 'addresses'`) | `user_id` | non | constructeur | `NotNull` |
| `label` | `string(50)` | `label` | oui | `null` | `Length(max: 50)` (ex. « Domicile ») |
| `firstName`, `lastName` | `string(100)` | | non | — | `NotBlank`, `Length(max: 100)` |
| `company` | `string(150)` | `company` | oui | `null` | `Length(max: 150)` |
| `line1` | `string(255)` | `line1` | non | — | `NotBlank`, `Length(max: 255)` |
| `line2` | `string(255)` | `line2` | oui | `null` | `Length(max: 255)` |
| `postalCode` | `string(20)` | `postal_code` | non | — | `NotBlank`, `Length(max: 20)` |
| `city` | `string(100)` | `city` | non | — | `NotBlank`, `Length(max: 100)` |
| `countryCode` | `string(2)`, `fixed` → `CHAR(2)` | `country_code` | non | — | `NotBlank`, `Country` |
| `phone` | `string(30)` | `phone` | oui | `null` | `Length(max: 30)` |
| `createdAt` / `updatedAt` | `datetime_immutable` | | non | constructeur | — |

- Identifiant UUIDv7 (et non `INT`) : l'adresse est manipulée dans des URL de l'espace client (`/compte/adresses/{id}`) ; accès contrôlé par un `AddressVoter` (propriétaire uniquement).
- `user` : `JoinColumn(nullable: false, onDelete: 'CASCADE')`.
- Aucune FK depuis `Order` : la commande copie l'adresse (snapshot), modifier ou supprimer une adresse du carnet ne change aucune commande.
- Adresse par défaut (livraison / facturation) : non modélisée ici (simple préférence d'interface, à ajouter si l'étape 9 le demande).
- Index : FK `user_id` (automatique).

### 3.12 `App\Entity\OrderShippingVatShare` — table `order_shipping_vat_share` [0002]

Ventilation figée des frais de port par taux de TVA (§2.6 bis). Immuable : `#[ORM\Entity(readOnly: true)]`, propriétés `readonly`, constructeur seul.

| Propriété | Type Doctrine | Colonne | Null | Validation |
|---|---|---|---|---|
| `id` | `integer` auto | PK | non | — |
| `order` | `ManyToOne` → `Order` (`inversedBy: 'shippingVatShares'`) | `order_id` | non | — |
| `vatRateBasisPoints` | `smallint`, `unsigned` | `vat_rate_basis_points` | non | `Range(min: 0, max: 10000)` |
| `shippingExclVatInCents` | `integer`, `unsigned` | `shipping_excl_vat_in_cents` | non | `PositiveOrZero` |
| `vatInCents` | `integer`, `unsigned` | `vat_in_cents` | non | `PositiveOrZero` |

- `order` : `JoinColumn(nullable: false, onDelete: 'CASCADE')`.
- Unicité : `#[ORM\UniqueConstraint(name: 'uniq_shipping_share_order_rate', columns: ['order_id', 'vat_rate_basis_points'])]`.
- Invariants (testés) : `Σ shippingExclVatInCents = Order.shippingExclVatInCents` ; `Σ vatInCents = Order.shippingVatInCents`.
- Usage : récapitulatif de TVA par taux de la facture = lignes groupées par taux + parts de port du même taux.

### 3.13 `App\Entity\ShippingZone` — table `shipping_zone` [0002]

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `integer` auto | PK | non | — | — |
| `name` | `string(100)`, `unique: true` | `name` | non | — | `NotBlank`, `Length(max: 100)`, `UniqueEntity('name')` (ex. « Belgique », « Union européenne », « Reste du monde ») |
| `position` | `integer` | `position` | non | `0` | `PositiveOrZero` |
| `countries` | `OneToMany` → `ShippingZoneCountry` (`mappedBy: 'zone'`) | — | — | | `Valid` |
| `rates` | `OneToMany` → `ShippingRate` (`mappedBy: 'zone'`) | — | — | | `Valid`, `Count(min: 1)` |

- `countries` et `rates` : `cascade: ['persist', 'remove']`, `orphanRemoval: true` (composition, éditée dans le CRUD de la zone via `CollectionField`). `rates` triés par `minItemsTotalExclVatInCents ASC`.
- `#[Assert\Callback]` : il existe un tarif avec `minItemsTotalExclVatInCents = 0` (tout panier a un prix de port) et pas deux tarifs au même seuil.
- Un pays absent de toute zone n'est **pas livrable** : le checkout refuse l'adresse de livraison (`UndeliverableCountryException`).

### 3.14 `App\Entity\ShippingZoneCountry` — table `shipping_zone_country` [0002]

| Propriété | Type Doctrine | Colonne | Null | Validation |
|---|---|---|---|---|
| `countryCode` | `string(2)`, `fixed` → `CHAR(2)`, **PK** (`#[ORM\Id]`, sans `GeneratedValue`) | `country_code` | non | `NotBlank`, `Country`, `UniqueEntity('countryCode')` |
| `zone` | `ManyToOne` → `ShippingZone` (`inversedBy: 'countries'`) | `zone_id` | non | `NotNull` |

- La clé primaire sur le code pays garantit **en base** qu'un pays appartient à une seule zone (impossible avec une colonne JSON de pays sur la zone).
- `zone` : `JoinColumn(nullable: false, onDelete: 'CASCADE')`.
- Code pays stocké en majuscules (setter `strtoupper`), validé par `Assert\Country`.

### 3.15 `App\Entity\ShippingRate` — table `shipping_rate` [0002]

| Propriété | Type Doctrine | Colonne | Null | Défaut | Validation |
|---|---|---|---|---|---|
| `id` | `integer` auto | PK | non | — | — |
| `zone` | `ManyToOne` → `ShippingZone` (`inversedBy: 'rates'`) | `zone_id` | non | — | `NotNull` |
| `minItemsTotalExclVatInCents` | `integer`, `unsigned` | `min_items_total_excl_vat_in_cents` | non | `0` | `PositiveOrZero` |
| `priceExclVatInCents` | `integer`, `unsigned` | `price_excl_vat_in_cents` | non | — | `PositiveOrZero` (0 = port offert) |

- `zone` : `JoinColumn(nullable: false, onDelete: 'CASCADE')`.
- Unicité : `UniqueConstraint(name: 'uniq_shipping_rate_zone_min', columns: ['zone_id', 'min_items_total_excl_vat_in_cents'])`.
- Sélection (service `App\Shipping\ShippingCostCalculator::priceExclVatFor(string $countryCode, int $itemsTotalExclVatInCents): int`) : zone du pays de **livraison**, puis tarif au plus grand seuil ≤ total HT des lignes. Le tarif n'est pas relié à `Order` : la commande fige le montant.
- Grille par seuil de montant HT (port dégressif / offert) ; une grille au poids ou au volume nécessiterait un poids produit : point ouvert.

### 3.16 `App\Entity\OrderSequence` — table `order_sequence` [0002]

Compteur de numérotation des commandes, une ligne par année.

| Propriété | Type Doctrine | Colonne | Null | Défaut |
|---|---|---|---|---|
| `year` | `smallint`, `unsigned`, **PK** (sans `GeneratedValue`) | `year` | non | — |
| `lastNumber` | `integer`, `unsigned` | `last_number` | non | `0` |

Mappée en entité uniquement pour que `make:migration` ne propose pas de supprimer la table ; elle n'est lue et écrite **qu'en SQL** par le générateur (§6).

---

## 4. Contraintes SQL ajoutées à la main

Doctrine ne génère pas de `CHECK` : ajout manuel dans la migration, `up()` et `down()`.

| Table | Contrainte | Migration |
|---|---|---|
| `menu_item` | `chk_menu_item_single_target` (§3.4) | `Version20261204095210` (existante) |
| `orders` | **[0002]** `chk_orders_totals CHECK (total_incl_vat_in_cents = total_excl_vat_in_cents + total_vat_in_cents)` | nouvelle (§8.2) |
| `orders` | **[0004]** `chk_orders_payment_complete CHECK ((payment_gateway IS NULL AND payment_reference IS NULL AND paid_at IS NULL) OR (payment_gateway IS NOT NULL AND payment_reference IS NOT NULL AND paid_at IS NOT NULL))` : les trois colonnes sont toutes nulles ou toutes renseignées | `Version20261205192409` |
| `orders` | **[0004]** `chk_orders_paid_status CHECK ((status IN ('paid', 'shipped', 'refunded')) = (paid_at IS NOT NULL))` : `paid_at` renseigné si et seulement si le statut est `paid`, `shipped` ou `refunded` | `Version20261205192409` |
| `orders` | **[0005]** `chk_orders_shipped_status CHECK ((status <> 'shipped' OR shipped_at IS NOT NULL) AND (shipped_at IS NULL OR status IN ('shipped', 'refunded')))` : une commande `shipped` a une date d'expédition ; cette date n'existe que pour `shipped` ou `refunded` | `Version20261206091128` |
| `orders` | **[0005]** `chk_orders_carrier_shipped CHECK ((carrier IS NULL) = (shipped_at IS NULL))` : transporteur et date d'expédition sont renseignés ensemble | `Version20261206091128` |
| `orders` | **[0005]** `chk_orders_tracking CHECK ((tracking_number IS NULL OR carrier IS NOT NULL) AND (shipped_at IS NULL OR tracking_number IS NOT NULL OR addresses_anonymized_at IS NOT NULL))` : pas de numéro sans transporteur ; numéro obligatoire après expédition, sauf adresses anonymisées (RGPD) | `Version20261206091128` |
| `order_item` | **[0002]** `chk_order_item_line_totals CHECK (line_total_excl_vat_in_cents = unit_price_excl_vat_in_cents * quantity AND line_total_incl_vat_in_cents = line_total_excl_vat_in_cents + line_vat_in_cents)` | nouvelle (§8.2) |

Les bornes des montants, stocks et quantités sont assurées par `UNSIGNED` (introspecté par DBAL, donc sans dérive de schéma) et par la validation. Le calcul de la TVA elle-même (arrondi) n'est pas vérifié en SQL : il l'est par les tests unitaires de `Vat`.

---

## 5. UUID sur MariaDB 11.4 — décision

Vérifié dans `vendor/` (DBAL 4.6.0, symfony/doctrine-bridge 7.4) :

- Pour `11.4.0-MariaDB`, DBAL sélectionne `MariaDB1010Platform` (le type natif n'est envisagé qu'à partir des plateformes 11.7 / 12.3, et aucune plateforme MariaDB ne surcharge `getGuidTypeDeclarationSQL()`).
- Le type `uuid` de Symfony (`AbstractUidType`) teste `PlatformHelper::hasNativeGuidType()` : faux ici, donc la colonne est **`BINARY(16)`** et les valeurs sont écrites via `Uuid::toBinary()`.
- **Décision** : `UuidType::NAME` → `BINARY(16)`. On n'utilise ni le type MariaDB natif `UUID` (non géré par DBAL 4.6 pour cette version), ni `guid` / `CHAR(36)` (36 octets au lieu de 16, index plus lourd).
- Conséquences : les identifiants sont illisibles tels quels dans phpMyAdmin (MariaDB n'a pas `BIN_TO_UUID()` : afficher via `HEX(id)` ou passer par l'application) ; toute requête DQL / QueryBuilder doit typer ses paramètres (`UuidType::NAME`). L'ordre temporel des UUIDv7 conserve la localité de l'index InnoDB.
- À réexaminer en cas de montée vers MariaDB ≥ 11.7 : un changement de plateforme DBAL pourrait modifier le type déclaré et générer une migration de conversion.

---

## 6. Numérotation des commandes `CMD-AAAA-NNNNNN` [0002]

- **Format** : `CMD-` + année sur 4 chiffres + `-` + numéro sur 6 chiffres complété par des zéros (`sprintf('CMD-%04d-%06d', $year, $n)`), ex. `CMD-2026-000042`. Au-delà de 999 999 commandes dans l'année, le numéro s'allonge (colonne `VARCHAR(20)`, regex `\d{6,}`). Numérotation **repartant à 1 chaque année**.
- **Moment** : attribué à l'**entrée dans `pending_payment`**. Les commandes restées au statut `cart` n'ont pas de numéro (`reference = NULL`) et n'en consomment pas.
- **Année** : celle de la date de transition dans le fuseau `Europe/Brussels`, obtenue via `Psr\Clock\ClockInterface` (testable).
- **Mécanisme** (décision utilisateur) — service `App\Order\OrderReferenceGenerator::next(\DateTimeImmutable $at): string`, SQL via la `Connection` DBAL de l'`EntityManager` :
  1. le générateur **exige une transaction active** (`$connection->isTransactionActive()`, sinon `\LogicException`) ;
  2. `INSERT INTO order_sequence (year, last_number) VALUES (:year, 0) ON DUPLICATE KEY UPDATE last_number = last_number` — garantit l'existence de la ligne de l'année, sans erreur si deux transactions la créent en même temps (la seconde attend le verrou de la première) ;
  3. `SELECT last_number FROM order_sequence WHERE year = :year FOR UPDATE` — **verrou exclusif de ligne** InnoDB, conservé jusqu'au `COMMIT` / `ROLLBACK` : les checkouts concurrents de la même année sont sérialisés ;
  4. `UPDATE order_sequence SET last_number = :next WHERE year = :year` avec `next = last_number + 1` ;
  5. retourne la référence formatée.
- **Branchement** : `App\EventSubscriber\OrderReferenceSubscriber` écoute `workflow.order_process.enter.pending_payment` (indépendant du nom de la transition, fixé à l'étape 9) et appelle `$order->assignReference($generator->next($clock->now()))`.
- **Transaction** : le service qui applique la transition (ex. `CheckoutHandler`, étape 9) enveloppe `workflow->apply()` **et** `flush()` dans `EntityManagerInterface::wrapInTransaction()`. Ainsi :
  - **pas de doublon** : verrou de ligne + index unique `uniq_orders_reference` en dernier filet ;
  - **pas de trou** : si quoi que ce soit échoue avant le `COMMIT` (garde, validation, flush), le `ROLLBACK` annule aussi l'incrément — le numéro n'est pas consommé. (À l'inverse d'un `AUTO_INCREMENT`, qui ne revient jamais en arrière.)
  - une commande annulée **garde** son numéro (pas de réutilisation) : la suite reste continue.
- **Isolation** : `REPEATABLE READ` (défaut InnoDB) convient, car `SELECT … FOR UPDATE` lit la dernière version validée. Garder la transaction courte (pas d'appel réseau à une passerelle de paiement à l'intérieur).
- Ce numéro de commande n'est **pas** un numéro de facture (numérotation de facture : hors périmètre, point ouvert).

---

## 7. RGPD : suppression de compte et conservation [0002]

### 7.1 Suppression d'un compte = anonymisation

Service `App\Gdpr\AccountAnonymizer::anonymize(User $user): void`, dans une transaction :

1. commandes **non payées** (`cart`, `pending_payment`) : transition d'annulation via le workflow (jamais `setStatus()`), puis `anonymizeAddresses()` immédiat (aucune obligation comptable sans paiement) ; commandes déjà `cancelled` sans paiement : `anonymizeAddresses()` immédiat. *Confirmé le 2026-12-05 (ADR 0003) : `cancelled` n'est atteignable qu'avant paiement ; un remboursement passe par `refunded` (depuis `paid` ou `shipped`).*
2. commandes **payées** (`paid`, `shipped`, `refunded`) : **conservées intactes** (obligation comptable), y compris leurs snapshots d'adresses jusqu'au délai légal (§7.2) ;
3. `User::anonymize()` :
   - `email` = `anonyme-<uuid en hexadécimal>@anonyme.invalid` (unique, domaine réservé `.invalid` de la RFC 2606 : aucun email ne peut partir) ;
   - `firstName` = `Anonyme`, `lastName` = `''` ;
   - `password` = chaîne aléatoire qui n'est pas un hash valide (`'!' . bin2hex(random_bytes(32))`) ;
   - `roles` = `[]` ; `anonymizedAt` = maintenant ;
4. suppression de toutes les `Address` du carnet (`orphanRemoval`).

La ligne `user` subsiste (FK `orders.user_id` en `RESTRICT`), sans donnée personnelle ; un `UserChecker` (étape 7) refuse toute connexion si `anonymizedAt !== null`.

### 7.2 Purge des snapshots d'adresses après le délai légal

- Paramètre **`app.gdpr.order_retention_years`** dans `config/services.yaml`, **valeur par défaut `10`**, injecté par `#[Autowire(param: ...)]`.
- Justification du défaut (à faire valider par le comptable du projet) : en Belgique, le Code de droit économique impose la conservation des livres et pièces comptables pendant 7 ans, et le Code de la TVA (art. 60) a porté la conservation des factures et documents TVA à 10 ans à partir de 2023. On retient la durée la plus longue ; le paramètre permet de l'ajuster sans code.
- Point de départ : **fin de l'année civile** de la commande. Commande Symfony `app:rgpd:anonymiser-adresses-commandes` (lancée par cron / Scheduler) : `anonymizeAddresses()` sur toutes les commandes dont `created_at < 1er janvier (année courante − N)` et `addresses_anonymized_at IS NULL`, par lots (`toIterable()` + `flush()` / `clear()` tous les 100).
- Après purge, la commande conserve : référence, statut, dates, montants, lignes (produits, prix, TVA), pays de livraison / facturation.

---

## 8. Plan d'implémentation (pour `dev-symfony`, puis `migrations`)

### 8.1 Étape 4 initiale (réalisée)

Entités de l'ADR 0001, mappings Vich, migration `Version20261204095210` (avec `chk_menu_item_single_target`). **Ne plus modifier cette migration.**

### 8.2 Ajouts de l'ADR 0002 — nouvelle migration

1. `src/Pricing/Vat.php` (classe finale, méthodes statiques `amount()` et `splitShipping()`), avec ses tests unitaires **avant** les entités.
2. Entités : modifier `Product`, `User`, `Order`, `OrderItem` (§3.5 à 3.8) ; créer `Embeddable/AddressSnapshot`, `Address`, `OrderShippingVatShare`, `ShippingZone`, `ShippingZoneCountry`, `ShippingRate`, `OrderSequence` et leurs repositories (pas de repository pour l'embeddable).
3. `config/services.yaml` : paramètre `app.gdpr.order_retention_years: 10`.
4. Services (peuvent être livrés à l'étape 9 s'ils dépendent du workflow) : `ShippingCostCalculator`, `OrderReferenceGenerator` + `OrderReferenceSubscriber`, `AccountAnonymizer`, commande `app:rgpd:anonymiser-adresses-commandes`. Les entités, elles, sont livrées maintenant.
5. Générer **une nouvelle migration** : `docker compose exec php php bin/console make:migration`, puis la **retoucher à la main** :
   - **renommages** : remplacer les `DROP` / `ADD` proposés par
     `ALTER TABLE product RENAME COLUMN price_in_cents TO price_excl_vat_in_cents`,
     `ALTER TABLE order_item RENAME COLUMN unit_price_in_cents TO unit_price_excl_vat_in_cents`,
     `ALTER TABLE orders RENAME COLUMN total_in_cents TO total_incl_vat_in_cents` (et l'inverse dans `down()`) ;
   - **`user.first_name` / `last_name`** (`NOT NULL`, sans défaut dans l'entité) : ajouter avec `DEFAULT ''` puis `ALTER TABLE user ALTER COLUMN first_name DROP DEFAULT` (idem `last_name`), pour accepter d'éventuels comptes existants ;
   - **`product.vat_rate_basis_points`** : `DEFAULT 2100` (présent dans l'entité, pas de dérive) ;
   - **`orders` et `order_item`** : nouvelles colonnes `NOT NULL` sans valeur rétroactive possible (adresses) → en tête de `up()` : `$this->abortIf((int) $this->connection->fetchOne('SELECT COUNT(*) FROM orders') > 0, 'Des commandes existent : vider orders / order_item (données de dev) avant de migrer.')` (aucun code ne crée encore de commande) ;
   - **contraintes `CHECK`** `chk_orders_totals` et `chk_order_item_line_totals` (§4) dans `up()`, `DROP CONSTRAINT` dans `down()` ;
   - vérifier l'index unique `reference`, les `UniqueConstraint` et les FK `ON DELETE` (CASCADE pour `address`, `order_shipping_vat_share`, `shipping_zone_country`, `shipping_rate`).
6. `docker compose exec php php bin/console doctrine:migrations:migrate -n` ; jamais `schema:update --force`.
7. Vérifications : `doctrine:schema:validate` (synchronisé hormis les `CHECK`), `lint:container`, puis un `make:migration` à blanc ne doit proposer **aucun** changement (pas de dérive entre entités et base).
8. Mettre à jour les factories Foundry existantes / à venir (étape 5) : `Product` avec taux, `User` avec prénom / nom, zones de démo (Belgique, UE, reste du monde) avec leurs pays et tarifs.

## 9. Tests à écrire (agent `testeur`)

- **Unitaires** (`tests/Unit/`) :
  - `setSlug()` : premier appel accepté, second appel avec une autre valeur → `LogicException`, même valeur → accepté (pour les 4 entités à slug).
  - `User` / `Order` / `Address` : un `id` UUID v7 existe dès la construction ; `Order` démarre en `OrderStatus::Cart`.
  - **[0002] `Vat::amount()`** : 1 999 à 21 % → 420 ; demi exact arrondi au supérieur (ex. base 50 à 1 % → 1 ; base 150 à 1 % → 2) ; taux 0 → 0 ; grands montants sans dépassement.
  - **[0002] `Vat::splitShipping()`** : un seul taux → une part = port ; deux taux (ex. bases 10 000 à 21 % et 5 000 à 6 %, port 1 000 → 667 / 333) ; restes égaux départagés vers le taux le plus élevé (bases égales, port impair) ; somme des parts = port dans tous les cas (test sur un jeu de valeurs varié) ; port 0 → aucune part.
  - **[0002] `OrderItem`** : montants de ligne figés au constructeur ; `fromProduct()` copie HT et taux ; modifier ensuite le `Product` ne change rien.
  - **[0002] `Order`** : `addItem()` puis `applyShipping()` → totaux = sommes des lignes + port ; `addItem()` après `applyShipping()` → `LogicException` ; `applyShipping()` deux fois → `LogicException` ; tout refus hors statut `cart` ; `isReadyForCheckout()` ; `assignReference()` une seule fois ; `anonymizeAddresses()` conserve le pays et est idempotente.
  - **[0002] `User::anonymize()`** : email en `.invalid`, rôles vides, mot de passe inutilisable, `anonymizedAt` renseigné.
  - `getRoles()` contient toujours `ROLE_USER`.
- **Validation** (`KernelTestCase`, validateur réel) :
  - `MenuItem` : 0, 2, 3 cibles → violation ; 1 cible → valide ; `url` en `javascript:alert(1)` ou `//exemple.org` → violation ; `/panier` et `https://exemple.org` → valides.
  - Slug invalide (`Cordes`, `cordes--anciennes`, `cordes_`) → violation ; slug dupliqué → violation `UniqueEntity`.
  - `Product` : `priceExclVatInCents = 0` → violation ; taux 1 900 → violation.
  - **[0002]** `Address` : pays `XX` → violation ; `ShippingZone` sans tarif au seuil 0 → violation ; pays déjà rattaché à une autre zone → violation.
- **Intégration base** (`KernelTestCase` + Foundry `ResetDatabase`, base de test créée **par les migrations** pour embarquer les `CHECK`) :
  - suppressions (ADR 0001) : famille avec instruments → refus ; instrument lié → `product.instrument_slug` à `NULL` ; produit commandé → `order_item.product_slug` à `NULL` ; menu → items supprimés ; `menu_item` à deux cibles en SQL brut → rejet `CHECK`.
  - aller-retour d'un `Order` : `find()` par UUID (objet et chaîne), statut relu comme `OrderStatus`, **snapshots d'adresses relus à l'identique**, parts de port relues.
  - **[0002]** insertion SQL brute d'une commande à totaux incohérents → rejet `chk_orders_totals`.
  - **[0002] `OrderReferenceGenerator`** : appels successifs → `…-000001`, `…-000002` ; changement d'année → repart à 1 ; transaction annulée → le numéro suivant n'a pas de trou ; appel hors transaction → `LogicException`.
  - **[0002] Concurrence** (test d'intégration avec deux connexions DBAL distinctes) : la seconde transaction attend le verrou de la première et obtient le numéro suivant, sans doublon.
  - **[0002] `AccountAnonymizer`** : commande payée conservée avec adresses intactes ; commande `pending_payment` annulée et anonymisée ; carnet vidé ; la ligne `user` subsiste.
  - **[0002] Commande RGPD** : avec horloge simulée, seules les commandes antérieures au 1er janvier (année − N) sont anonymisées.

## 10. Points ouverts (non tranchés)

- **Devise** : EUR unique implicite ; multi-devises non prévu.
- **Référence de paiement** (`paymentReference` sur `Order`) : ajoutée à l'étape 10 (§3.7, [ADR 0004](decisions/0004-paiement-factice-stock-email.md)) ; entité `Payment` par tentative écartée pour le paiement factice.
- **Traduction** (anglais, espagnol, portugais) : les slugs-clés primaires restent la forme française canonique ; des slugs traduits demanderont des entités de traduction séparées.
- **Nettoyage des images produits orphelines** (conservées volontairement, §2.5).
- **[0002] nouveaux, à faire trancher** :
  - TVA du pays de destination (guichet OSS) pour les ventes à distance dans l'UE au-delà de 10 000 € par an, et autoliquidation pour les clients professionnels avec numéro de TVA : le modèle applique toujours le taux belge du produit.
  - Numérotation des **factures** (distincte du numéro de commande) et génération de la facture.
  - Grille de port au **poids / volume** (instruments lourds ou encombrants) : impose un poids produit.
  - Durée de conservation légale (défaut 10 ans) : **à faire valider** par un comptable ou un juriste.
  - Adresse par défaut dans le carnet (préférence d'interface).
