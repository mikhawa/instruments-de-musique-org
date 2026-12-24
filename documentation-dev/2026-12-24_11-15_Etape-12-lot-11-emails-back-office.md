# Étape 12, lot 11 : emails et back-office

- **Date** : 2026-12-24 11:15
- **Branche** : feature/12-design-level-06-to-15

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| dev-symfony | sonnet (Sonnet 5.6) | emails et `admin.css`, envoi réel dans Mailpit, captures, tests ciblés : OK |
| session principale | opus (claude-opus-5-6) | brief, relecture du code et de trois captures, fiche |
| verificateur | haiku (claude-haiku-5-5) | linters et quatre suites PHPUnit : OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/emails/_layout.html.twig` — créé
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_shipped.html.twig` — modifié
- `assets/styles/admin.css` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-24_11-15_Etape-12-lot-11-emails-back-office.md` — créé

## Résumé des changements

- Emails HTML : gabarit commun (bandeau, carte de 600 px au maximum, bouton « Consulter ma commande »), thème clair, couleurs de la charte en styles en ligne, polices système, totaux en tableau. Contenu, montants et versions texte inchangés.
- Back-office : `--ea-primary` et `--ea-primary-foreground` d'EasyAdmin alignées sur `primary` / `on-primary`, sur `:root` et `.ea-dark-scheme`.
- Contrastes mesurés tous AA (minimum 4,58 : encadré « Paiement simulé » des emails).

## Raison

Lot 11 du plan `docs/architecture/plans/etape-12-design.md`.

## Vérification

`verificateur` : OK. Linters, PHPStan et php-cs-fixer sans erreur ; Unit 233 tests, Validation 71, Integration 267 (13 min 42), Functional 319 (29 min 19) ; aucune dépréciation. Durées environ deux fois plus longues qu'au lot 10 bis le même jour (6 min 56 et 11 min 58), cause non établie.

Non vérifiés : vrais clients de messagerie (Chromium seulement) ; lien « Suivre mon colis » (`trackingUrl` toujours `null`) ; focus clavier, pagination active et cases à cocher de l'admin.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « Reprendre ici ».

## Message de commit proposé

Code déjà commité par l'humain (`e4e0504`). Pour la fiche et la mémoire :

```
docs: fiche du lot 11 et point de reprise (étape 12)
```
