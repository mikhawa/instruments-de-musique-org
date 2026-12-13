# Étape 12, lot 7 : panier, tunnel de commande, paiement factice et filtre `vat_rate`

- **Date** : 2026-12-13 19:52
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | orchestration, brief (filtre `vat_rate` ajouté au lot sur décision de l'humain), correctif d'une ligne, rédaction de la fiche |
| dev-symfony | sonnet | design du panier, du tunnel et du paiement factice, `checkout.css`, suppression de `legacy.css`, filtre `vat_rate` + test ; 228 unitaires et 310 fonctionnels OK |
| verificateur | haiku | lints, PHPStan, php-cs-fixer, `tests/Unit` (228), `tests/Functional` (310) OK ; **KO de conformité** : un formatage manuel du taux restait dans `account/orders/show.html.twig:90` |
| session principale | opus (claude-opus-5-5) | correctif : `{{ rate|vat_rate }}` ; `lint:twig` OK, `CommandesClientFonctionnelTest` 8 tests OK |
| verificateur | haiku | revérification ciblée du correctif (voir « Vérification ») |

**Échecs et reprises** : verdict KO du premier passage de `verificateur` (usage oublié de la logique de taux dupliquée sur `order.vatSummary`), corrigé par la session principale puis revérifié.

## Fichier(s) modifié(s)

- `src/Twig/VatRateExtension.php` — créé
- `tests/Unit/VatRateExtensionTest.php` — créé
- `templates/checkout/_steps.html.twig` — créé
- `assets/styles/pages/checkout.css` — créé
- `assets/styles/legacy.css` — supprimé
- `assets/styles/app.css` — modifié
- `assets/styles/base.css` — modifié (`.visually-hidden`)
- `templates/cart/index.html.twig` — modifié
- `templates/components/CartLive.html.twig` — modifié
- `templates/checkout/addresses.html.twig` — modifié
- `templates/checkout/review.html.twig` — modifié
- `templates/payment/show.html.twig` — modifié
- `templates/payment/_fake_banner.html.twig` — modifié
- `templates/payment/fake_gateway.html.twig` — modifié
- `templates/product/show.html.twig` — modifié (`vat_rate`)
- `templates/admin/order/detail.html.twig` — modifié (`vat_rate`, 2 usages)
- `templates/account/orders/show.html.twig` — modifié (`vat_rate`, 2 usages dont le correctif)
- `tests/Functional/CheckoutFonctionnelTest.php` — modifié

## Résumé des changements

- Filtre `vat_rate` (`App\Twig\VatRateExtension`, `#[AsTwigFilter]`) : points de base → « 21 % », « 5,5 % », « 12,5 % » ; calcul en entiers, taux négatif refusé (`InvalidArgumentException`). Remplace les formatages dupliqués ; corrige le bug « 5,5 % affiché 6 % » (fiche produit, détail de commande admin).
- Panier (`CartLive`) : `data-label` par cellule (empilement mobile), boutons de quantité `.btn-icon` avec `aria-label`, « Retirer » en `.btn-secondary`, « Passer commande » en `a.btn`, panier vide en carte, encart `.cart-summary` ; classes `.cart*` et actions Live conservées. Fil d'Ariane sur `/panier`.
- Tunnel : indicateur d'étapes `checkout/_steps.html.twig` (`ol`, `aria-current="step"`) ; choix d'adresse en options-cartes avec de vrais `radio` ; « Hors zone » en `.badge` ; montants lus depuis la commande.
- Paiement factice : boutons `scenario` en `.btn` / `.btn-secondary`, bandeau `alert alert-warning fake-banner` sans style en ligne ; noms de champs et jetons CSRF inchangés (contrôlé par `verificateur`).
- `legacy.css` supprimé : `.muted` et `.cart-*` dans `pages/checkout.css`, `.visually-hidden` dans `base.css`.
- Non vérifié : rendu navigateur (mobile 390 px, thèmes, contraste du bandeau) ; sous 768 px l'indicateur d'étapes masque les libellés des étapes non courantes.
- Suggestion : CLAUDE.md §4.2 bis (« Affichage ») pourrait mentionner `vat_rate` à côté de `money` (non modifié).

## Raison

Lot 7 du plan `docs/architecture/plans/etape-12-design.md` (et reports du lot 4) ; filtre `vat_rate` ajouté au lot à la demande de l'humain, après la remarque du lot 6.

## Vérification

1er passage `verificateur` sur `efc3973` : linters, PHPStan, php-cs-fixer, `tests/Unit` 228 / 3391, `tests/Functional` 310 / 1209 (9 min 56) OK ; KO de conformité sur `account/orders/show.html.twig:90`. Correctif appliqué ; revérification ciblée par `verificateur` : **OK** — `lint:twig` (50), plus aucun formatage manuel de taux dans `templates/`, clés de `Order::vatSummary()` en `int`, `CommandesClient` + `AnnulationCommande` + `PaiementFactice` 44 tests / 250 assertions, `VatRateExtensionTest` 9 tests OK. Non bloquant : aucun test fonctionnel n'asserte le texte du tableau de TVA (piste pour le lot 12).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » (sauvegarde pour reprise dans une nouvelle session) et « Points ouverts » (taux de TVA soldé) mis à jour.

## Message de commit proposé

Le lot est commité (`efc3973`). Pour le correctif et la fiche :

```
fix: taux de TVA du récapitulatif de commande client par le filtre vat_rate ; docs: fiche du lot 7 de l'étape 12 et point de reprise
```
