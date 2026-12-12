<?php

declare(strict_types=1);

namespace App\Inventory;

use App\Entity\User;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ajustement manuel du stock depuis l'administration, sous verrou de ligne (concurrence avec le paiement).
 */
final class StockAdjuster
{
    public function __construct(
        private readonly ProductRepository $products,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'monolog.logger.admin')] private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param int $expectedStock stock affiché à l'administrateur au moment de la saisie
     *
     * @throws \InvalidArgumentException stock négatif
     */
    public function adjust(string $slug, int $expectedStock, int $newStock, User $admin): StockAdjustment
    {
        if ($newStock < 0) {
            throw new \InvalidArgumentException('Le stock ne peut pas être négatif.');
        }

        $adjustment = $this->entityManager->wrapInTransaction(function () use ($slug, $expectedStock, $newStock): StockAdjustment {
            $levels = $this->products->lockStockLevels([$slug]);
            if (!isset($levels[$slug])) {
                return new StockAdjustment(StockAdjustmentResult::ProductGone);
            }
            if ($levels[$slug] !== $expectedStock) {
                return new StockAdjustment(StockAdjustmentResult::StockChanged, $levels[$slug]);
            }
            if ($newStock === $expectedStock) {
                return new StockAdjustment(StockAdjustmentResult::Unchanged);
            }

            $this->products->setStockLevel($slug, $newStock);

            return new StockAdjustment(StockAdjustmentResult::Adjusted);
        });

        if (StockAdjustmentResult::Adjusted === $adjustment->result) {
            $this->logger->info('Stock ajusté par l\'administration.', [
                'product' => $slug,
                'oldStock' => $expectedStock,
                'newStock' => $newStock,
                'admin' => $admin->getId()->toRfc4122(),
            ]);
        }

        return $adjustment;
    }
}
