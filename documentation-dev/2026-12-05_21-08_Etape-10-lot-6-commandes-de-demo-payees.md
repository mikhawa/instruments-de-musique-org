# Étape 10 — lot 6 : commandes de démo payée et expédiée

- **Date** : 2026-12-05 21:08
- **Branche** : feature/10-paiement-factice

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | orchestration, rédaction de la fiche, point de reprise |
| dev-symfony | sonnet | lot 6 : deux commandes de démo par le vrai parcours de paiement, fixtures rechargées en dev — OK |
| verificateur | haiku | lot 6 : **OK** |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `src/Story/DemoStory.php` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-05_21-08_Etape-10-lot-6-commandes-de-demo-payees.md` — créé

## Résumé des changements

- `DemoStory` reçoit `PaymentResultHandler` et `FakePaymentGateway` ; méthode privée `payer()` : `handle(simulate($order, FakePaymentScenario::Success))`, `\LogicException` si l'issue n'est pas `PaymentOutcome::Paid`.
- Nouvelles commandes de démo : `CMD-2026-000003` **payée** (client de démo, adresse BE, `cajon-flamenco` × 1 + `partition-suites-violoncelle-bach` × 2, TVA 21 % et 6 %) et `CMD-2026-000004` **expédiée** (adresse FR, `trompette-si-bemol-etude` × 1, puis `Ship`). Harpe et timbale (stock 1) non utilisées, pour démontrer le refus sur le dernier exemplaire.
- Après `doctrine:fixtures:load -n` : statuts 000001 `pending_payment`, 000002 `cancelled`, 000003 `paid`, 000004 `shipped` (`paid_at` et référence `FAKE-…` remplis) ; stocks cajón 25 → 24, partitions 40 → 38, trompette 9 → 8 ; deux emails de confirmation remis à Mailpit par le worker.
- Tests qui chargent `DemoStory` (`DemoStoryTest`, `FrontPublicTest`) : inchangés (ils ne comptent ni commandes ni stock).

## Raison

Plan `docs/architecture/plans/etape-10-paiement.md` lot 6 : disposer de commandes de démo payée et expédiée créées par le chemin réel (workflow, paiement, stock, email).

## Vérification

`verificateur` : **OK** — PHPStan sans erreur, php-cs-fixer 0 fichier, `lint:container` / `lint:twig` / `lint:yaml` OK, PHPUnit 378 tests / 4017 assertions ; transitions uniquement via `OrderWorkflow` / `PaymentResultHandler`. Aucun test n'a encore été ajouté (lot 7).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire ».

## Message de commit proposé

```
feat(demo): commandes de démo payée et expédiée via la passerelle factice

Lot 6 de l'étape 10 : CMD-2026-000003 payée (BE, deux taux de TVA) et
CMD-2026-000004 expédiée (FR), créées par PaymentResultHandler.
```
