# Étape 7 — Authentification (connexion, inscription, espace compte) et durcissement après audit

- **Date** : 2026-12-04 16:46
- **Branche** : feature/07-authentification

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, arbitrage des points d'audit, rédaction de la fiche, mise à jour de `PLAN.md` et `.claude/MEMORY.md` |
| dev-symfony | sonnet | Implémentation : provider entity, `form_login` + CSRF, déconnexion CSRF, `login_throttling`, `UserChecker`, inscription, `/compte`, liens d'en-tête, 11 tests fonctionnels — 198 tests verts |
| auditeur-securite | opus | Audit (lecture + essais curl sur la stack de dev) : aucune faille critique / haute ; 3 moyennes, 5 basses, 6 remarques |
| dev-symfony | sonnet | Corrections M1, M2, M3, B2, B3, B4, I1, I2, I3 — 204 tests verts |
| verificateur | haiku | PHPUnit + lint container / Twig / YAML : OK |

**Échecs et reprises** : aucun. Les changements ont été commités par l'humain au fil de l'eau (`dabd997`, `eeb5d62`, `dbb2c14`) ; reste non commité un ajustement de `RegistrationController.php` (signature de `render()` pour le statut 429) et les fichiers de suivi.

## Fichier(s) modifié(s)

- `composer.json` — modifié (`symfony/rate-limiter`, `symfony/security-csrf`)
- `composer.lock` — modifié
- `config/reference.php` — modifié (régénéré par Flex)
- `config/packages/security.yaml` — modifié
- `config/packages/translation.yaml` — modifié (`default_locale: fr`, fallbacks `fr`)
- `config/packages/rate_limiter.yaml` — créé (limiteur `inscription`)
- `src/Security/UserChecker.php` — créé
- `src/Controller/SecurityController.php` — créé
- `src/Controller/RegistrationController.php` — créé
- `src/Controller/AccountController.php` — créé
- `src/Dto/RegistrationData.php` — créé
- `src/Form/RegistrationFormType.php` — créé
- `src/Service/UserRegistrar.php` — créé
- `src/Exception/EmailDejaUtiliseException.php` — créé
- `src/Repository/UserRepository.php` — modifié (`PasswordUpgraderInterface`)
- `src/Entity/User.php` — modifié (`__serialize()`)
- `templates/base.html.twig` — modifié (liens de compte)
- `templates/security/login.html.twig` — créé
- `templates/security/register.html.twig` — créé
- `templates/security/register_limite.html.twig` — créé
- `templates/account/index.html.twig` — créé
- `tests/Functional/AuthentificationTest.php` — créé
- `tests/Unit/Security/UserCheckerTest.php` — créé
- `tests/Unit/UserSerializationTest.php` — créé
- `PLAN.md` — modifié (étape 7 cochée)
- `.claude/MEMORY.md` — modifié

## Résumé des changements

- Provider entity `User` (email), firewall `main` : `form_login` avec CSRF, `logout` avec CSRF, `login_throttling` (5 / 15 min par utilisateur + IP), `user_checker`, hiérarchie `ROLE_ADMIN` > `ROLE_USER`, `access_control` `^/admin` → `ROLE_ADMIN`, `^/compte` → `ROLE_USER`.
- Routes `/connexion`, `/deconnexion`, `/inscription`, `/compte` ; utilisateur déjà connecté redirigé depuis connexion / inscription.
- Inscription : DTO `RegistrationData` (12 caractères min., `NotCompromisedPassword` avec `skipOnError`, `UniqueEntity`, domaine `anonyme.invalid` refusé), `UserRegistrar` (hachage, `ROLE_USER` imposé), connexion automatique par `Security::login()`.
- `UserChecker` : un compte anonymisé (ADR 0002) est refusé avec la même clé de message que des identifiants invalides (« Identifiants invalides. »).
- Durcissement après audit : limiteur `inscription` (5 POST / heure / IP, 429), locale par défaut `fr`, doublon concurrent intercepté (`UniqueConstraintViolationException` → erreur de formulaire, `resetManager()`), `upgradePassword()`, hash du mot de passe remplacé par un `crc32c` en session, `form_errors(form)`, `#[IsGranted('ROLE_USER')]` sur `AccountController`.
- Tests : connexion OK / KO, compte anonymisé refusé (hash valide, donc refusé par le seul `UserChecker`), messages en français, inscription OK / doublon / mot de passe court / domaine interdit / 429, `/compte`, déconnexion, règle `/admin` (via `access_map`, faute de route `/admin`), tests unitaires du `UserChecker` et de la sérialisation.

## Raison

Étape 7 de `PLAN.md` ; prérequis du panier et de la commande (pas de commande sans compte, ADR 0002) et du back-office réservé à `ROLE_ADMIN`.

## Vérification

`verificateur` : **OK** — 204 tests, 3433 assertions, 0 échec ; `lint:container`, `lint:twig`, `lint:yaml` OK.

## Mémoire

`.claude/MEMORY.md` mis à jour : Point de reprise, Décisions, Points ouverts.

## Message de commit proposé

```
fix: statut 429 de la page de limitation d'inscription et suivi de l'étape 7 (fiche, PLAN, mémoire)
```
