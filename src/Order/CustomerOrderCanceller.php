<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Order;
use App\Enum\OrderStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Annulation d'une commande par son propriétaire (avant paiement), par le workflow « order_process ».
 */
final class CustomerOrderCanceller
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Aucune exception pour les cas attendus : Doctrine ferme l'EntityManager si une exception sort de la transaction.
     */
    public function cancel(Order $order): CancellationResult
    {
        return $this->entityManager->wrapInTransaction(function () use ($order): CancellationResult {
            // Relecture sous verrou de ligne : un paiement concurrent (étape 10) est sérialisé avec l'annulation.
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (OrderStatus::Cancelled === $order->getStatus()) {
                return CancellationResult::AlreadyCancelled;
            }

            if (!$this->workflow->can($order, OrderTransition::Cancel)) {
                return CancellationResult::NotCancellable;
            }

            $this->workflow->apply($order, OrderTransition::Cancel);

            return CancellationResult::Cancelled;
        });
    }
}
