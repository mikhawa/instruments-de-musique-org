# Back-office (EasyAdmin 5)

Guide pour les administrateurs et les développeurs. Décisions : [ADR 0005](../architecture/decisions/0005-back-office-easyadmin.md) ; plan : [étape 11](../architecture/plans/etape-11-back-office.md).

Toutes les commandes s'exécutent dans le conteneur `php` (`docker compose exec php ...`).

---

## 1. Accès

- Tableau de bord : `/admin` (menu : Contenu, Boutique, Livraison, Clients).
- Réservé à `ROLE_ADMIN` : la règle `^/admin` de `access_control` et `#[IsGranted('ROLE_ADMIN')]` sur chaque contrôleur CRUD s'appliquent.
- Un client connecté reçoit une **403** ; un visiteur anonyme est redirigé vers la connexion.
- Chemins en français : `/admin/familles`, `/admin/instruments`, `/admin/menus`, `/admin/entrees-de-menu`, `/admin/produits`, `/admin/commandes`, `/admin/zones-de-livraison`, `/admin/pays-livres`, `/admin/utilisateurs`.

### Créer le premier administrateur

Le compte doit exister : l'utilisateur s'inscrit sur le site (`/inscription`), puis :

```bash
docker compose exec php php bin/console app:utilisateur:role-admin client@example.test
```

- Option `--retirer` : retire le rôle au lieu de l'attribuer.
- Refus (code de sortie en échec) : adresse inconnue, compte anonymisé, dernier administrateur actif.
- La commande passe par le même service que l'écran Clients (`AdminRoleManager`) ; la règle « pas soi-même » ne s'applique pas à la console.

En développement, les fixtures créent `admin@example.test` (mot de passe dans le `README.md`). Il n'y a pas de fixtures en préproduction : la commande ci-dessus est le seul moyen d'obtenir un premier administrateur.

---

## 2. Clients (`/admin/utilisateurs`)

Lecture seule : email, prénom, nom, profil, dates, nombre de commandes. Le mot de passe n'est jamais affiché. Créer, modifier ou supprimer un compte n'est pas possible.

Trois actions, toutes en POST avec jeton CSRF et confirmation :

| Action | Conditions d'affichage et de validation |
|---|---|
| Promouvoir administrateur | compte non anonymisé, non administrateur |
| Retirer le rôle administrateur | compte administrateur, pas le sien, pas le dernier administrateur actif |
| Anonymiser le compte | compte non anonymisé, non administrateur, pas le sien |

- Pour anonymiser un administrateur, retirez-lui d'abord le rôle.
- L'anonymisation est **irréversible** : l'email et le nom sont remplacés, le compte n'est pas supprimé. Les commandes non payées sont annulées ; les commandes payées sont conservées (obligation comptable). Aucun email ne part vers un compte anonymisé.
- Les conditions sont revérifiées côté serveur, même si le bouton est masqué.

---

## 3. Champs définitifs

- **Slugs** (familles, instruments, menus, produits) : saisis à la création, absents de l'édition. Ils servent d'URL et de clé primaire : pour en changer un, créez un nouvel élément.
- **Code pays** d'une ligne « Pays livrés » : saisi à la création seulement.
- **Stock initial** d'un produit : saisi à la création seulement ; ensuite, seule l'action « Ajuster le stock » le modifie (§4).

---

## 4. Stock (« Ajuster le stock »)

Accessible depuis la liste des produits et depuis leur fiche (`/admin/produits/{id}/stock`).

1. Le formulaire affiche le stock actuel (stock attendu) et un champ « Nouveau stock » (entier positif ou nul).
2. À l'envoi, la valeur est comparée sous verrou de ligne (le même verrou que le paiement) :
   - si le stock a changé entre-temps, rien n'est écrit et le message indique le stock actuel ; recommencez la saisie ;
   - si la valeur est identique, le formulaire ne fait rien (« stock inchangé ») ;
   - sinon le stock est mis à jour.
3. Chaque ajustement est journalisé (§7).

Le formulaire d'édition d'un produit n'écrit jamais le stock : une édition éditoriale ne peut pas écraser une vente en cours.

---

## 5. Dépublier plutôt que supprimer

Familles, instruments, menus, entrées de menu et produits ont un champ « Publié ». Un élément non publié disparaît du site (une page publique renvoie 404) sans rien perdre : **dépubliez** plutôt que supprimer.

La suppression est refusée, avec un message et un retour à la fiche, dans les cas suivants (`DeletionGuard`) :

- famille contenant des instruments, rattachée à des menus, ou cible d'entrées de menu ;
- instrument ciblé par une entrée de menu ;
- produit figurant dans une commande (un produit jamais commandé peut être supprimé) ;
- zone de livraison contenant encore des pays.

La suppression des commandes et des clients est désactivée : une commande ne se supprime pas, un compte ne se supprime pas (anonymisation, §2).

---

## 6. Zones et tarifs de livraison

Le port se calcule ainsi : la **zone** du pays de livraison, puis le tarif au plus grand seuil inférieur ou égal au total HT des lignes du panier.

### Zones (`/admin/zones-de-livraison`)

- Chaque zone a un nom, une position et ses tarifs (« À partir de » HT en euros, « Port HT », 0 = offert).
- Règles de validation : au moins un tarif ; un tarif au seuil **0** obligatoire ; deux tarifs ne peuvent pas avoir le même seuil.
- Une zone qui contient encore des pays ne se supprime pas.

### Pays livrés (`/admin/pays-livres`)

- Une ligne = un pays (code ISO) rattaché à **une seule** zone. Un pays déjà rattaché à une autre zone est refusé.
- Déplacer un pays vers une autre zone se fait par modification de la ligne.
- Un pays absent de la liste n'est pas livrable (refus au checkout).

### Effets

- Les commandes déjà passées ne changent pas : le port y est figé.
- Un client en cours de commande qui voit le port changer doit confirmer à nouveau.

### Échanger deux seuils

Le seuil est unique par zone (index `uniq_shipping_rate_zone_min`). Pour échanger deux seuils, faites-le en **deux enregistrements** : d'abord déplacer le premier tarif vers un seuil libre, enregistrer, puis appliquer les valeurs définitives. Un échange dans une seule soumission provoque une erreur (409 ou 500) : Doctrine applique les mises à jour une à une.

---

## 7. Commandes (`/admin/commandes`)

Lecture seule (liste, filtres, fiche). Deux transitions seulement, toutes deux passent par `AdminOrderTransitioner` :

| Transition | Depuis | Effet |
|---|---|---|
| **Expédier** | `payée` | Formulaire (transporteur, numéro de suivi), puis statut `expédiée` et email au client |
| **Annuler la commande** | `en attente de paiement` | Statut `annulée`, définitif |

Jamais proposés : le paiement (`pay`, réservé au passage de paiement) et le remboursement (`refund`, à définir avec Stripe). Une commande payée ne peut donc pas être annulée depuis l'admin.

### Expédition

- **Transporteur** : bpost, PostNL, DHL, UPS, Colissimo, Mondial Relay, Autre transporteur.
- **Numéro de suivi** : 4 à 40 caractères, lettres, chiffres et tirets. Les espaces sont supprimés et les lettres mises en majuscules ; le numéro est enregistré sous cette forme.
- La date d'expédition est celle de la validation.
- **Email** au client (numéro de suivi, transporteur, produits, adresse de livraison) : il est mis en file et envoyé par le worker. Après une modification du gabarit ou du code, `docker compose restart worker`.
- Aucun lien de suivi pour l'instant : les URL de suivi des transporteurs sont à définir.
- Si le compte est anonymisé, la commande s'expédie quand même, mais **aucun email** n'est envoyé (le message de confirmation l'indique).
- Expédition refusée si les adresses de la commande ont été anonymisées (RGPD).

---

## 8. Produits, familles, instruments

### Images

- Formats : JPEG, PNG, WebP.
- Taille maximale : 5 Mo ; surface maximale : 25 millions de pixels. Pas de dimension minimale imposée.
- Fichiers : `public/uploads/families/`, `public/uploads/instruments/`, `public/uploads/products/` ; seul le nom du fichier est en base.

### Textes riches

- Éditeur Trix **sans pièces jointes** (les fichiers joints sont désactivés).
- À l'affichage, le texte est nettoyé (`sanitize_html('app.rich_text')`), sur le site comme dans l'admin.

### Prix

- Saisie en euros (`19,99` ou `19.99`, deux décimales au maximum, 7 chiffres avant la virgule au plus).
- Stockés en centimes (entiers) ; affichés en euros. Aucun `float`.

---

## 9. Journal d'administration

Les actions d'administration sont écrites dans le canal de journal `admin` (niveau `info`), jamais en email ni en nom :

| Événement | Données journalisées |
|---|---|
| Rôle administrateur attribué ou retiré | identifiant du compte, identifiant de l'auteur (ou `console`) |
| Compte anonymisé | identifiant du compte, identifiant de l'auteur |
| Stock ajusté | slug du produit, ancien stock, nouveau stock, identifiant de l'administrateur |
| Transition de commande (expédition, annulation) | identifiant et référence de la commande, transition, identifiant de l'administrateur |

- Dev : `var/log/dev.log`.
- Prod : sortie d'erreur (`php://stderr`), au format JSON.

```bash
docker compose exec php tail -n 50 var/log/dev.log
```

---

## 10. Limites connues

- Liste des transporteurs figée dans le code (`App\Shipping\Carrier`) et pas d'URL de suivi : à définir (ADR 0005).
- Pas de numéro de facture ni de remboursement depuis l'admin (à définir avec Stripe).
