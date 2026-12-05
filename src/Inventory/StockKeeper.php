<?php

declare(strict_types=1);

namespace App\Inventory;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Contrôle et décrémentation du stock au paiement (ADR 0004 §2). Un produit dépublié mais en stock reste vendable.
 */
final class StockKeeper
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Lecture SANS verrou : alerte non bloquante de la page de paiement.
     *
     * @return list<StockShortage>
     */
    public function previewShortages(Order $order): array
    {
        [$demand, $orphans] = $this->demand($order);

        return $this->findShortages($order, $demand, $orphans, $this->products->findStockLevels(array_keys($demand)));
    }

    /**
     * Verrouille les lignes product concernées (FOR UPDATE, slugs triés) et renvoie les ruptures.
     *
     * @return list<StockShortage>
     *
     * @throws \LogicException hors transaction
     */
    public function lockAndFindShortages(Order $order): array
    {
        $this->assertTransaction();
        [$demand, $orphans] = $this->demand($order);

        return $this->findShortages($order, $demand, $orphans, $this->products->lockStockLevels(array_keys($demand)));
    }

    /**
     * Décrémente le stock de chaque produit (UPDATE conditionnel).
     *
     * @throws \LogicException            hors transaction
     * @throws InsufficientStockException 0 ligne modifiée, ou ligne sans produit (filet)
     */
    public function withdraw(Order $order): void
    {
        $this->assertTransaction();
        [$demand, $orphans] = $this->demand($order);

        if ([] !== $orphans) {
            throw new InsufficientStockException(\sprintf('Commande %s : une ligne ne correspond plus à un produit.', $order->getId()->toRfc4122()));
        }

        ksort($demand);
        foreach ($demand as $slug => $quantity) {
            if (!$this->products->decrementStock((string) $slug, $quantity)) {
                throw new InsufficientStockException(\sprintf('Stock insuffisant pour « %s » (commande %s).', $slug, $order->getId()->toRfc4122()));
            }
        }
    }

    /**
     * Quantités demandées par slug (lignes regroupées) et lignes sans produit.
     *
     * @return array{array<string, int>, list<OrderItem>}
     */
    private function demand(Order $order): array
    {
        $demand = [];
        $orphans = [];
        foreach ($order->getItems() as $item) {
            $slug = $item->getProduct()?->getSlug();
            if (null === $slug) {
                $orphans[] = $item;
                continue;
            }
            $demand[$slug] = ($demand[$slug] ?? 0) + $item->getQuantity();
        }

        return [$demand, $orphans];
    }

    /**
     * @param array<string, int> $demand
     * @param list<OrderItem>    $orphans
     * @param array<string, int> $levels
     *
     * @return list<StockShortage>
     */
    private function findShortages(Order $order, array $demand, array $orphans, array $levels): array
    {
        $shortages = [];
        foreach ($orphans as $item) {
            $shortages[] = new StockShortage($item->getProductName(), null, $item->getQuantity(), 0);
        }

        foreach ($demand as $slug => $requested) {
            $available = $levels[$slug] ?? 0;
            if ($available >= $requested) {
                continue;
            }
            $shortages[] = new StockShortage($this->nameOf($order, (string) $slug), (string) $slug, $requested, $available);
        }

        return $shortages;
    }

    private function nameOf(Order $order, string $slug): string
    {
        foreach ($order->getItems() as $item) {
            if ($item->getProduct()?->getSlug() === $slug) {
                return $item->getProductName();
            }
        }

        return $slug;
    }

    private function assertTransaction(): void
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Cette opération sur le stock exige une transaction active.');
        }
    }
}
