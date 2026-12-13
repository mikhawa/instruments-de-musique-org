# Étape 12 — lot 2 : thème clair / sombre par cookie

- **Date** : 2026-12-13 11:31
- **Branche** : feature/12-design-level-01

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (Claude Opus 5.5) | Brief, attente du phpunit resté actif, retrait d'un attribut inutile, fiche, mémoire |
| dev-symfony | sonnet | Enum `Theme`, extension Twig `theme()`, bouton et contrôleur Stimulus, CSS du bouton, tests ; suite fonctionnelle complète non validée (voir ci-dessous) |
| verificateur | haiku | Verdict OK (suite fonctionnelle complète relancée seule) |

**Échecs et reprises** : `dev-symfony` a lancé la suite fonctionnelle en arrière-plan puis une seconde fois : deux `phpunit` simultanés, le second a échoué au reset Foundry de `app_test` et écrasé le journal du premier. La session principale a attendu la fin du processus restant (journal inexploitable), puis `verificateur` a relancé la suite seul : OK.

## Fichier(s) modifié(s)

- `src/Design/Theme.php` — créé
- `src/Twig/ThemeExtension.php` — créé
- `templates/base.html.twig` — modifié
- `templates/partials/_theme_toggle.html.twig` — créé
- `assets/controllers/theme_controller.js` — créé
- `assets/controllers/hello_controller.js` — supprimé
- `assets/styles/components.css` — créé
- `assets/styles/app.css` — modifié
- `tests/Unit/Design/ThemeTest.php` — créé
- `tests/Unit/Architecture/ThemeControleurSansReseauTest.php` — créé
- `tests/Functional/ThemeCookieTest.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-13_11-31_Etape-12-lot-2-theme-par-cookie.md` — créé

## Résumé des changements

- `enum Theme` (`light` / `dark`, `COOKIE_NAME = 'theme'`) ; `ThemeExtension::theme()` lit le cookie (chaîne seulement, via `cookies->all()` car `InputBag::get()` lève une exception sur un tableau) et renvoie la valeur de l'enum ou `null`.
- `<html>` reçoit `data-theme` seulement pour une valeur de la liste blanche ; sinon `prefers-color-scheme` s'applique.
- Bouton icône (soleil / lune en SVG, `hidden` sans JavaScript, `aria-pressed` rendu côté serveur si connu) dans l'en-tête actuel ; `theme_controller.js` pose `data-theme` et le cookie (`Path=/; Max-Age=31536000; SameSite=Lax`, `Secure` en HTTPS), sans `fetch()` ; resynchronisé à chaque visite Turbo.
- `components.css` (couche `components`) : `.btn-icon` 40 × 40, bascule des icônes selon le thème.
- Garde-fou d'architecture : le contrôleur ne contient ni `fetch(` ni `XMLHttpRequest`. `hello_controller.js` (exemple du squelette) supprimé.

## Raison

Lot 2 du plan de l'étape 12 (ADR 0006) : thème choisi mémorisé par cookie, rendu serveur sans flash.

## Vérification

`verificateur` : **OK** — lint container / Twig / YAML OK ; PHPStan sans erreur ; php-cs-fixer 0 fichier ; `tests/Unit` 219 OK ; `tests/Functional` 299 tests OK (8 min 59 s) ; `curl` : `dark` / `light` → attribut, sans cookie et `sepia` → aucun attribut ; bouton présent et `hidden`. Non vérifié : bascule au navigateur (clic, clavier, navigation Turbo).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise ».

## Message de commit proposé

```
feat: thème clair / sombre par cookie (enum Theme, bascule Stimulus, bouton d'en-tête) — étape 12, lot 2
```
