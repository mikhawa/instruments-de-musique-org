<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Inventory\StockKeeper;
use App\Inventory\StockShortage;
use App\Order\CancellationResult;
use App\Order\CustomerOrderCanceller;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Repository\OrderRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Point d'entrée unique du résultat d'un paiement (ADR 0004 §2) : verrou de la commande, pré-contrôle du stock,
 * puis transition « pay » (ou « cancel » d'office en cas de rupture), dans une seule transaction.
 */
final class PaymentResultHandler
{
    public const string CANCEL_REASON_KEY = 'cancel_reason';

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly OrderWorkflow $workflow,
        private readonly StockKeeper $stock,
        private readonly CustomerOrderCanceller $canceller,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Aucune exception pour les cas attendus : l'EntityManager reste ouvert.
     */
    public function handle(PaymentResult $result): PaymentHandling
    {
        $order = $this->orders->find($result->orderId);
        if (null === $order) {
            $this->logger->warning('Résultat de paiement pour une commande inconnue.', [
                'order' => $result->orderId->toRfc4122(),
                'gateway' => $result->gateway,
                'transaction' => $result->transactionReference,
            ]);

            return new PaymentHandling(PaymentOutcome::UnknownOrder, null);
        }

        return match ($result->status) {
            PaymentStatus::Abandoned => $this->abandon($order),
            PaymentStatus::Declined => $this->decline($order, $result),
            PaymentStatus::Succeeded => $this->succeed($order, $result),
        };
    }

    private function abandon(Order $order): PaymentHandling
    {
        $outcome = match ($this->canceller->cancel($order)) {
            CancellationResult::Cancelled => PaymentOutcome::Cancelled,
            CancellationResult::AlreadyCancelled => PaymentOutcome::AlreadyCancelled,
            CancellationResult::NotCancellable => PaymentOutcome::NotCancellable,
        };

        return new PaymentHandling($outcome, $order);
    }

    private function decline(Order $order, PaymentResult $result): PaymentHandling
    {
        $outcome = $this->entityManager->wrapInTransaction(function () use ($order, $result): PaymentOutcome {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if (OrderStatus::PendingPayment === $order->getStatus()) {
                $this->logger->notice('Paiement refusé.', $this->logContext($order, $result));

                return PaymentOutcome::Declined;
            }

            return $this->isPaidStatus($order) ? PaymentOutcome::AlreadyPaid : PaymentOutcome::NotPayable;
        });

        return new PaymentHandling($outcome, $order);
    }

    private function succeed(Order $order, PaymentResult $result): PaymentHandling
    {
        return $this->entityManager->wrapInTransaction(function () use ($order, $result): PaymentHandling {
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

            if ($this->isPaidStatus($order)) {
                if ($result->transactionReference !== $order->getPaymentReference()) {
                    $this->logger->warning('Double encaissement à rembourser.', $this->logContext($order, $result));
                }

                return new PaymentHandling(PaymentOutcome::AlreadyPaid, $order);
            }

            if (!$this->workflow->can($order, OrderTransition::Pay)) {
                if (OrderStatus::Cancelled === $order->getStatus()) {
                    $this->logger->warning('Paiement reçu pour une commande annulée.', $this->logContext($order, $result));
                }

                return new PaymentHandling(PaymentOutcome::NotPayable, $order);
            }

            $shortages = $this->stock->lockAndFindShortages($order);
            if ([] !== $shortages) {
                // Annulation d'office dans la même transaction : la commande est verrouillée, « cancel » n'a pas de garde.
                $this->workflow->apply($order, OrderTransition::Cancel, [self::CANCEL_REASON_KEY => 'out_of_stock']);
                $this->logger->notice('Rupture de stock au paiement : commande annulée.', $this->logContext($order, $result) + [
                    'slugs' => array_values(array_filter(array_map(static fn (StockShortage $shortage): ?string => $shortage->productSlug, $shortages))),
                ]);

                return new PaymentHandling(PaymentOutcome::OutOfStock, $order, $shortages);
            }

            $this->workflow->apply($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => $result]);
            $this->logger->info('Commande payée.', $this->logContext($order, $result));

            return new PaymentHandling(PaymentOutcome::Paid, $order);
        });
    }

    private function isPaidStatus(Order $order): bool
    {
        return \in_array($order->getStatus(), [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded], true);
    }

    /**
     * @return array<string, string|null>
     */
    private function logContext(Order $order, PaymentResult $result): array
    {
        return [
            'order' => $order->getId()->toRfc4122(),
            'reference' => $order->getReference(),
            'gateway' => $result->gateway,
            'transaction' => $result->transactionReference,
        ];
    }
}
