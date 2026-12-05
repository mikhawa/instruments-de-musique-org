<?php

declare(strict_types=1);

namespace App\Gdpr;

use App\Enum\OrderStatus;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Anonymisation des adresses des commandes au-delà des délais de conservation : d'abord les commandes jamais payées
 * (délai court), puis toutes les commandes (délai légal).
 */
final class OrderAddressPurger
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderRepository $orders,
        private readonly OrderWorkflow $workflow,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return array{unpaid: int, all: int}
     */
    public function countEligible(\DateTimeImmutable $paidCutoff, \DateTimeImmutable $unpaidCutoff): array
    {
        return [
            'unpaid' => $this->orders->countUnpaidPurgeEligible($unpaidCutoff),
            'all' => $this->orders->countAllPurgeEligible($paidCutoff),
        ];
    }

    /**
     * Commandes jamais payées : les `pending_payment` sont annulées par le workflow, puis les adresses anonymisées.
     * Un lot = une transaction, sous verrou de ligne.
     *
     * @return int nombre de commandes traitées
     */
    public function purgeUnpaid(\DateTimeImmutable $cutoff, int $batchSize = 100): int
    {
        $total = 0;
        do {
            $traitees = $this->entityManager->wrapInTransaction(function () use ($cutoff, $batchSize): int {
                $now = $this->clock->now();
                $lot = $this->orders->findUnpaidPurgeBatchForUpdate($cutoff, $batchSize);
                foreach ($lot as $order) {
                    if (OrderStatus::PendingPayment === $order->getStatus()) {
                        $this->workflow->apply($order, OrderTransition::Cancel);
                    }
                    $order->anonymizeAddresses($now);
                }

                return count($lot);
            });
            $this->entityManager->clear();
            $total += $traitees;
        } while ($traitees > 0);

        return $total;
    }

    /**
     * Délai légal, tous statuts : à lancer après purgeUnpaid(), qui a déjà traité les commandes non payées.
     *
     * @return int nombre de commandes traitées
     */
    public function purgeAll(\DateTimeImmutable $cutoff, int $batchSize = 100): int
    {
        $total = 0;
        do {
            $now = $this->clock->now();
            $lot = $this->orders->findAllPurgeBatch($cutoff, $batchSize);
            foreach ($lot as $order) {
                $order->anonymizeAddresses($now);
            }
            $this->entityManager->flush();
            $this->entityManager->clear();
            $total += count($lot);
        } while ([] !== $lot);

        return $total;
    }
}
