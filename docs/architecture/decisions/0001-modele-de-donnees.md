# 0001 — Modèle de données (entités, identifiants, relations)

- **Date :** 2026-12-04
- **Statut :** accepté — complétée par [ADR 0002](0002-adresses-tva-port-numerotation-rgpd.md) (renommage des colonnes de prix en HT / TTC, adresses, TVA, port, numérotation, RGPD)
- **Détail :** [`docs/architecture/database-schema.md`](../database-schema.md)

## Contexte

Étape 4 de `PLAN.md` : aucune entité n'existe. CLAUDE.md §4 impose des slugs comme clés primaires (`InstrumentFamily`, `Instrument`, `Menu`, `Product`), des UUIDv7 pour `Order` et `User`, des montants en centimes entiers, un `OrderItem` snapshot immuable, un statut de commande piloté par le workflow `order_process` et des images gérées par VichUploader. Plusieurs points restaient à trancher : garantie d'immuabilité des slugs, cible polymorphe de `MenuItem`, comportement à la suppression, identifiants de `MenuItem` / `OrderItem`, type SQL des UUID sur MariaDB 11.4.

Versions vérifiées dans `vendor/` : Doctrine ORM 3.8, DBAL 4.6.0, symfony/doctrine-bridge et workflow 7.4, VichUploader 3.0.0, EasyAdmin 5.

## Décision

1. **Huit entités + une enum** : `InstrumentFamily`, `Instrument`, `Menu`, `MenuItem`, `Product`, `User`, `Order` (table `orders`, `order` étant réservé), `OrderItem` ; `App\Enum\OrderStatus` (BackedEnum `string`).

2. **Slug-clé primaire non modifiable** : `VARCHAR(150)`, sans `GeneratedValue`, propriété `private ?string $slug = null` et **setter à usage unique** (`LogicException` si on tente de remplacer une valeur existante). Validation : `NotBlank`, format `^[a-z0-9]+(?:-[a-z0-9]+)*$`, `UniqueEntity`. Dans EasyAdmin, `SlugField` (cible `name`) à la création seulement, champ désactivé à l'édition. Génération côté code via `SluggerInterface`.
   - *Écarté — propriété `readonly`* : une propriété `readonly` non initialisée lève une `Error` à la lecture (formulaire « new » d'EasyAdmin, `__toString()`), et une valeur par défaut `null` l'empêcherait d'être affectée ensuite.
   - *Écarté — slug obligatoire au constructeur* : EasyAdmin et le composant Form instancient l'entité sans argument, avant que le nom soit saisi ; il faudrait surcharger `createEntity()` partout.

3. **UUIDv7** pour `User` et `Order` : type `UuidType::NAME`, généré dans le constructeur (`Uuid::v7()`), donc disponible avant `flush()`. Sur MariaDB 11.4, DBAL 4.6 choisit `MariaDB1010Platform` sans type GUID natif : la colonne est **`BINARY(16)`**.
   - *Écarté — type natif MariaDB `UUID`* : non utilisé par DBAL 4.6 pour cette version du serveur.
   - *Écarté — `guid` / `CHAR(36)`* : plus volumineux, index plus lourd, sans gain.

4. **`MenuItem` et `OrderItem` en `INT AUTO_INCREMENT`** : ni nom naturel ni exposition publique (ils sont toujours lus à travers leur `Menu` ou leur `Order`, dont l'accès est contrôlé) ; l'entier est le plus simple pour EasyAdmin et les jointures.
   - *Écarté — UUID* : coût de stockage et de lisibilité sans bénéfice de sécurité, puisque l'autorisation porte sur le parent.

5. **Cible polymorphe de `MenuItem`** : trois colonnes nullables (`family_slug` FK, `instrument_slug` FK, `url`) avec la règle « exactement une » garantie **deux fois** : `#[Assert\Callback]` (message utilisateur, filtrage des schémas d'URL dangereux) et contrainte SQL `CHECK` ajoutée à la main dans la migration (intégrité même hors application).
   - *Écarté — héritage Doctrine (STI/CTI) par type de cible* : trois sous-classes pour un seul champ, CRUD EasyAdmin plus lourd.
   - *Écarté — colonnes `target_type` + `target_id` génériques* : aucune clé étrangère possible, donc aucune intégrité référentielle.

6. **Suppressions** :
   - `Instrument → InstrumentFamily`, `Menu → InstrumentFamily`, `MenuItem → InstrumentFamily / Instrument` : **RESTRICT** (on dépublie plutôt que de supprimer ; EasyAdmin affiche un message sur `ForeignKeyConstraintViolationException`). `SET NULL` sur `MenuItem` violerait la règle « exactement une cible ».
   - `MenuItem → Menu`, `OrderItem → Order` : **CASCADE** (composition), avec `orphanRemoval` côté `Menu` uniquement (les lignes de commande ne se suppriment jamais).
   - `Product → Instrument` (optionnel) : **SET NULL** (le produit reste en vente).
   - `Order → User` : **RESTRICT** (historique des commandes).
   - `OrderItem → Product` : FK nullable **SET NULL**. Le snapshot (`productName`, `productImage`, `unitPriceInCents`) est la seule source pour l'affichage ; la FK ne sert qu'à la traçabilité et au stock.
     - *Écarté — pas de FK, simple copie du slug* : un slug libéré puis réutilisé par un autre produit créerait une fausse correspondance.

7. **`OrderItem` immuable** : `#[ORM\Entity(readOnly: true)]`, propriétés `readonly`, toutes les valeurs au constructeur (fabrique `fromProduct()`), aucun setter. Le mapping Vich `products` est configuré en `delete_on_update: false` / `delete_on_remove: false` avec `SmartUniqueNamer`, pour que le fichier référencé par `productImage` survive au remplacement ou à la suppression de l'image du produit.

8. **Montants, stocks, quantités** : `int` PHP, colonne `INT UNSIGNED`, suffixe `InCents` pour les montants. `Order.totalInCents` est stocké, recalculé par `Order::addItem()` (autorisé seulement au statut `cart`).

9. **Statut de commande** : colonne `status VARCHAR(32)` avec `enumType: OrderStatus::class`. Le workflow `order_process` utilisera `marking_store: { type: method, property: status }` ; le `MethodMarkingStore` de Symfony 7.4 gère les `BackedEnum` via `setStatus(OrderStatus $status, array $context = [])`. Ce setter public est imposé par le marking store : il est marqué `@internal` et aucun autre code de `src/` ne l'appelle (contrôle par `verificateur`).
   - *Écarté — propriété publique (éventuellement `private(set)`)* : le marking store écrit la propriété depuis l'extérieur de la classe ; une propriété publique en écriture serait pire qu'un setter documenté.

10. **Images** : `imageFilename VARCHAR(255) NULL` + propriété `File` non mappée (`#[Vich\UploadableField]`) + `updatedAt` modifié dans `setImageFile()`, pour `InstrumentFamily` (mapping `families`), `Instrument` (`instruments`) et `Product` (`products`), vers `public/uploads/<mapping>/`. Formats acceptés : JPEG, PNG, WebP (pas de SVG).

## Conséquences

- Les colonnes de clés étrangères vers les entités à slug sont des `VARCHAR(150)` : jointures un peu plus lourdes qu'avec des entiers, acceptable au volume visé.
- Les requêtes sur `User` / `Order` doivent typer leurs paramètres UUID (`UuidType::NAME`) ; les identifiants binaires ne sont pas lisibles directement dans phpMyAdmin. Une montée vers MariaDB ≥ 11.7 pourrait changer la plateforme DBAL et nécessiter une migration de conversion : à vérifier avant toute mise à jour du serveur.
- La contrainte `CHECK` de `menu_item` est maintenue à la main dans les migrations (invisible pour DBAL) ; la base de test doit être créée par les migrations pour l'inclure.
- Supprimer une famille ou un instrument référencé exige de nettoyer d'abord ses dépendances : la dépublication est le chemin normal.
- Les images produits remplacées restent sur le disque : un nettoyage des fichiers orphelins (non référencés par `product` ni `order_item`) sera à prévoir.
- `setStatus()` existe mais ne doit jamais être appelé hors du workflow : règle à faire respecter en revue.
- Les slugs sont la forme française canonique ; la traduction future nécessitera des slugs traduits séparés des clés primaires.
- Restent ouverts (non tranchés ici) : adresses, TVA / HT-TTC / frais de port, devise, commande sans compte, numéro de commande lisible, référence de paiement (étape 10), anonymisation RGPD.
