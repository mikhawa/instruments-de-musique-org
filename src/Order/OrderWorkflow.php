<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Order;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Point d'entrée unique pour changer le statut d'une commande (workflow « order_process »).
 * Les écouteurs (numérotation, stock, email) écrivent dans la même transaction que la transition.
 */
final class OrderWorkflow
{
    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function can(Order $order, OrderTransition $transition): bool
    {
        return $this->orderProcess->can($order, $transition->value);
    }

    /**
     * Applique la transition dans la transaction EN COURS (aucun flush) : les écouteurs écrivent dans la même transaction.
     *
     * @param array<string, mixed> $context
     *
     * @throws \LogicException               hors transaction
     * @throws NotEnabledTransitionException transition interdite depuis l'état courant ou garde bloquante
     */
    public function apply(Order $order, OrderTransition $transition, array $context = []): void
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Une transition de commande doit s\'exécuter dans une transaction active.');
        }

        foreach (array_keys($context) as $key) {
            if (str_starts_with((string) $key, 'workflow_disable_')) {
                throw new \LogicException(\sprintf('La clé de contexte « %s » est interdite : elle sauterait des écouteurs (stock, email).', $key));
            }
        }

        $this->orderProcess->apply($order, $transition->value, $context);
    }

    /**
     * Ouvre une transaction, applique la transition, flush et commit.
     *
     * @param array<string, mixed> $context
     *
     * @throws NotEnabledTransitionException
     */
    public function transition(Order $order, OrderTransition $transition, array $context = []): void
    {
        $this->entityManager->wrapInTransaction(function () use ($order, $transition, $context): void {
            $this->apply($order, $transition, $context);
        });
    }

    /**
     * @return list<OrderTransition> transitions possibles depuis l'état courant (administration, étape 11)
     */
    public function enabledTransitions(Order $order): array
    {
        $enabled = [];
        foreach ($this->orderProcess->getEnabledTransitions($order) as $transition) {
            $enabled[] = OrderTransition::from($transition->getName());
        }

        return $enabled;
    }
}
