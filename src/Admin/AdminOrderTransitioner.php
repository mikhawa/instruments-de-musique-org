<?php

declare(strict_types=1);

namespace App\Admin;

use App\Entity\Order;
use App\Entity\User;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Shipping\ShipmentDetails;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Transitions de commande déclenchées depuis l'administration : expédition et annulation seulement
 * (jamais `pay`, `checkout` ni `refund`, ADR 0005).
 */
final class AdminOrderTransitioner
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'monolog.logger.admin')] private readonly LoggerInterface $logger,
    ) {
    }

    /** Sans verrou : affichage des boutons. */
    public function canShip(Order $order): bool
    {
        return $this->workflow->can($order, OrderTransition::Ship);
    }

    /** Sans verrou : affichage des boutons. */
    public function canCancel(Order $order): bool
    {
        return $this->workflow->can($order, OrderTransition::Cancel);
    }

    /**
     * $admin est null pour le chargement des données de démo.
     */
    public function ship(Order $order, ShipmentDetails $shipment, ?User $admin): AdminTransitionResult
    {
        return $this->run($order, OrderTransition::Ship, [ShipmentDetails::CONTEXT_KEY => $shipment, 'actor' => 'admin'], $admin);
    }

    public function cancel(Order $order, User $admin): AdminTransitionResult
    {
        return $this->run($order, OrderTransition::Cancel, ['cancel_reason' => 'admin', 'actor' => 'admin'], $admin);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function run(Order $order, OrderTransition $transition, array $context, ?User $admin): AdminTransitionResult
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($order, $transition, $context): AdminTransitionResult {
            // Relecture sous verrou de ligne : sérialisée avec un paiement concurrent (PaymentResultHandler).
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (!$this->workflow->can($order, $transition)) {
                return AdminTransitionResult::NotAllowed;
            }

            $this->workflow->apply($order, $transition, $context);

            return AdminTransitionResult::Applied;
        });

        if (AdminTransitionResult::Applied === $result) {
            $this->logger->info('Transition de commande par l\'administration.', [
                'order' => $order->getId()->toRfc4122(),
                'reference' => $order->getReference(),
                'transition' => $transition->value,
                'admin' => $admin?->getId()->toRfc4122() ?? 'demo',
            ]);
        }

        return $result;
    }
}
