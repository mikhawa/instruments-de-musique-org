# Lien avec Google Stitch pour l'étape 12 (design)

- **Date** : 2026-12-12 20:58
- **Branche** : feature/12-design-before-quality

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | lecture du projet Stitch via le serveur MCP `stitch`, mise à jour des fichiers de plan, rédaction de la fiche |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `PLAN.md` — modifié
- `CLAUDE.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-12_20-58_Lien-Stitch-etape-12.md` — créé

## Résumé des changements

- Étape 12 de `PLAN.md` : Google Stitch désigné comme source du design (projet privé « instruments-de-musique.net », id `17688454438812429589`, lu par Claude Code via le serveur MCP `stitch`). Le projet contient la charte « Résonance — Design System » et 8 écrans (accueil, atlas / encyclopédie, fiche instrument, panier et tunnel d'achat, en bureau et mobile).
- Nouvelles tâches : copie versionnée de la charte (`docs/design/stitch-resonance.md`), validation de la direction artistique à partir de « Résonance », écrans manquants à dessiner dans Stitch, choix CSS simple ou Tailwind sans Node.js (recommandation : CSS simple).
- Règle : Stitch est une référence visuelle ; son HTML (Tailwind, Google Fonts, Material Symbols par CDN, textes d'exemple) n'est jamais copié tel quel.
- `CLAUDE.md` §9 : source Stitch ajoutée à la ligne « Charte graphique ».
- Rien n'est implémenté (à la demande de l'humain).

## Raison

L'humain dessine le design dans son compte Google Stitch et veut que le lien soit noté dans les plans avant de commencer l'étape 12.

## Vérification

Sans objet (documentation seulement).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », projet Stitch, règle « référence visuelle seulement » et choix CSS encore ouvert.

## Message de commit proposé

```
docs: Google Stitch comme source du design de l'étape 12 (PLAN.md, CLAUDE.md, mémoire)
```
