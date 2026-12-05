# 0002 — Adresses, TVA, frais de port, numérotation des commandes, RGPD

- **Date :** 2026-12-04
- **Statut :** accepté — complète l'[ADR 0001](0001-modele-de-donnees.md)
- **Détail :** [`docs/architecture/database-schema.md`](../database-schema.md) (sections marquées **[0002]**, §2.6 bis, §3.5 à §3.16, §6, §7, §8.2)

## Contexte

L'ADR 0001 laissait ouverts les adresses, la TVA, les frais de port, la commande sans compte, le numéro de commande lisible et l'anonymisation RGPD. L'utilisateur les a tranchés sur le fond :

- carnet d'adresses par client et adresses de livraison / facturation figées dans la commande ;
- prix saisis HT, taux de TVA par produit, arrondi par ligne, TVA sur le port au taux du panier avec ventilation au prorata si plusieurs taux ;
- grille de port par pays / zone ;
- pas de commande sans compte ;
- numéro `CMD-AAAA-NNNNNN` attribué au passage en `pending_payment`, par une table compteur verrouillée par `SELECT … FOR UPDATE` ;
- anonymisation des comptes et purge des adresses des commandes après le délai légal.

Le modèle de l'ADR 0001 est déjà implémenté et migré (`Version20261204095210`) : les ajouts passent par une **nouvelle** migration.

## Décision

1. **Carnet d'adresses** : entité `Address` (UUIDv7, car exposée dans les URL de l'espace client et protégée par un voter), `ManyToOne` vers `User` en `ON DELETE CASCADE`, maximum 10 par client.
2. **Snapshots d'adresses** : `#[ORM\Embeddable] AddressSnapshot` immuable (propriétés `readonly`), embarqué deux fois dans `Order` (`shipping_*`, `billing_*`), copié depuis `Address` à la création de la commande. Aucune FK de `Order` vers `Address`. `Order` reçoit son client et ses deux adresses **au constructeur** : une commande n'existe jamais sans adresses.
   - *Écarté — FK vers `Address`* : modifier ou supprimer une adresse réécrirait l'historique.
   - *Écarté — entité `OrderAddress` séparée* : une jointure et un cycle de vie de plus pour deux valeurs toujours présentes ; l'embeddable est plus simple et reste immuable.
   - *Écarté — embeddable nullable* : non pris en charge par Doctrine ORM 3 ; d'où la création de la commande avec ses adresses.
3. **TVA** :
   - prix HT (`priceExclVatInCents`) et taux par produit en **points de base** (`SMALLINT UNSIGNED`, `2100` = 21 %), limité aux taux belges 0 / 6 / 12 / 21 % par validation ;
   - toute la règle de calcul est centralisée dans une classe pure `App\Pricing\Vat` ;
   - **arrondi par ligne** : TVA ligne = `intdiv(HT ligne × taux + 5000, 10000)`, soit un arrondi au centime, au demi supérieur ;
   - les totaux de la commande sont les **sommes** des lignes et des parts de port ;
   - `OrderItem` fige HT unitaire, taux, HT ligne, TVA ligne et TTC ligne ; `Order` fige les totaux HT, TVA et TTC, plus le port HT et la TVA du port ;
   - renommages : `price_in_cents` devient `price_excl_vat_in_cents`, `unit_price_in_cents` devient `unit_price_excl_vat_in_cents`, `total_in_cents` devient `total_incl_vat_in_cents`, par `RENAME COLUMN` écrit à la main.
   - *Écarté — `DECIMAL` ou pourcentage en `float` pour le taux* : interdit par la règle des montants et des taux sans flottant ; les points de base restent exacts en entier.
   - *Écarté — recalculer les montants à l'affichage* : un changement de règle ou de taux modifierait des commandes passées.
4. **TVA sur le port : oui, au taux du panier**. Si le panier mêle plusieurs taux, le port HT `S` est ventilé au prorata du HT de chaque taux :
   - part entière `intdiv(S × B_r, B)` ;
   - les centimes résiduels sont attribués un par un aux plus grands restes ; à égalité, au taux le plus élevé (on ne collecte jamais moins de TVA) ;
   - la somme des parts vaut exactement `S` ;
   - la TVA de chaque part est arrondie comme une ligne ;
   - stockage : entité immuable `OrderShippingVatShare` (taux, part HT, TVA ; unique par commande et taux) et totaux du port sur `Order`.
   - *Écarté — colonne JSON de ventilation* : pas de contrainte d'unicité ni d'agrégation SQL possibles (récapitulatif TVA par taux).
5. **Frais de port** : trois entités.
   - `ShippingZone` (nom unique, position).
   - `ShippingZoneCountry` : clé primaire = code pays ISO 3166-1 alpha-2 en `CHAR(2)`, ce qui garantit en base qu'un pays appartient à une seule zone.
   - `ShippingRate` : seuil de montant HT des lignes et prix HT du port ; un tarif au seuil 0 est obligatoire par zone.
   - Un pays hors zone n'est pas livrable.
   - La commande fige le montant, sans FK vers la grille.
   - *Écarté — liste JSON de pays sur la zone* : aucune garantie d'unicité d'un pays entre zones.
6. **Commande sans compte : non.** `Order.user` reste non nul, en `RESTRICT`.
7. **Numéro de commande** `CMD-AAAA-NNNNNN` : colonne `reference VARCHAR(20)` unique, `NULL` au statut `cart`.
   - Attribution par un écouteur de `workflow.order_process.enter.pending_payment`, via `OrderReferenceGenerator`.
   - Mécanisme : table compteur `order_sequence (year PK, last_number)`. Dans la **même transaction** que la transition et le `flush()` :
     1. `INSERT … ON DUPLICATE KEY UPDATE` crée la ligne de l'année si besoin ;
     2. `SELECT last_number … FOR UPDATE` pose un verrou exclusif de ligne jusqu'au commit ;
     3. `UPDATE last_number = n + 1`.
   - Le générateur refuse de s'exécuter hors transaction.
   - L'année est prise dans le fuseau `Europe/Brussels`, via `ClockInterface`, et la numérotation repart à 1 chaque année.
   - Garanties : **pas de doublon** (verrou de ligne et index unique) ; **pas de trou** (un rollback annule aussi l'incrément) ; une commande annulée garde son numéro.
   - *Écarté — `AUTO_INCREMENT` ou séquence MariaDB* : les valeurs consommées par une transaction annulée ne sont jamais rendues, ce qui crée des trous.
   - *Écarté — `MAX(numéro) + 1`* : risque de doublon sous concurrence sans verrou de table.
8. **RGPD** :
   - **Supprimer un compte, c'est l'anonymiser**. La ligne `user` est conservée : la FK des commandes reste valide en `RESTRICT`.
   - Le compte anonymisé reçoit un email `anonyme-<hex>@anonyme.invalid`, le prénom « Anonyme », un nom vide, un mot de passe inutilisable, des rôles vides et une date `anonymizedAt` ; son carnet d'adresses est supprimé ; un `UserChecker` y bloque toute connexion.
   - Les commandes non payées sont annulées par le workflow et leurs adresses anonymisées immédiatement.
   - Les commandes payées sont conservées intactes jusqu'au délai légal. Ensuite, une commande planifiée remplace leurs snapshots par une version anonymisée qui ne garde que le pays, et renseigne `addressesAnonymizedAt`.
   - Le délai est le paramètre `app.gdpr.order_retention_years` (défaut **10 ans**), compté depuis la fin de l'année civile de la commande. Ce défaut correspond à la durée belge la plus longue identifiée : 7 ans pour les pièces comptables (Code de droit économique), 10 ans pour les documents TVA (art. 60 du Code de la TVA, depuis 2023). **Il reste à faire valider par un comptable ou un juriste.**
   - *Écarté — suppression physique du `User`* : impossible sans casser l'historique comptable (FK) ni perdre le lien client–commande pendant la durée de conservation.
9. **Contraintes `CHECK`** écrites à la main dans la nouvelle migration :
   - `orders` : TTC = HT + TVA ;
   - `order_item` : HT ligne = HT unitaire × quantité, et TTC ligne = HT ligne + TVA ligne.

## Conséquences

- Nouvelle migration, à retoucher à la main : trois `RENAME COLUMN` (au lieu des `DROP` / `ADD` générés), colonnes `first_name` / `last_name` ajoutées avec un défaut temporaire puis `DROP DEFAULT`, deux `CHECK`, et un `abortIf` si des commandes existent déjà (leurs adresses ne peuvent pas être reconstituées).
- **CLAUDE.md §4.2** cite `unitPriceInCents` : à remplacer par `unitPriceExclVatInCents` (à faire par la session principale ; l'architecte ne modifie pas CLAUDE.md).
- Le constructeur de `Order` change (`User`, deux `AddressSnapshot`) et `setUser()` disparaît. L'ordre de construction est imposé : lignes, puis port, puis transition vers `pending_payment`, gardée par `isReadyForCheckout()`.
- Le panier (`CartLiveComponent`, étape 8) doit calculer avec `App\Pricing\Vat` pour afficher exactement les montants de la future commande.
- Le TTC d'une ligne de quantité *n* peut différer de *n* × TTC unitaire affiché d'au plus ⌊*n*/2⌋ centimes : effet assumé de l'arrondi par ligne.
- Les checkouts d'une même année sont sérialisés sur une ligne de `order_sequence` : négligeable au volume visé, mais la transaction doit rester courte (aucun appel à une passerelle de paiement à l'intérieur).
- Le modèle applique toujours la TVA belge du produit : vente à distance UE au-delà du seuil OSS et autoliquidation B2B non couvertes.
- L'hypothèse « `cancelled` uniquement avant paiement » est **confirmée** par l'humain (2026-12-05) : `cancel` depuis `cart` ou `pending_payment` seulement, `refund` depuis `paid` ou `shipped`. Le workflow est défini dans l'[ADR 0003](0003-commande-workflow-checkout-rgpd.md).
- Restent ouverts :
  - devise (EUR implicite) ;
  - `paymentReference` (étape 10) ;
  - slugs traduits ;
  - nettoyage des images orphelines ;
  - et, nouveaux : TVA OSS / B2B, numérotation des factures, port au poids ou au volume, validation du délai de conservation, adresse par défaut.
