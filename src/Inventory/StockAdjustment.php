<?php

declare(strict_types=1);

namespace App\Inventory;

/**
 * Résultat d'un ajustement de stock ; `currentStock` est renseigné quand le stock lu diffère de l'attendu.
 */
final readonly class StockAdjustment
{
    public function __construct(
        public StockAdjustmentResult $result,
        public ?int $currentStock = null,
    ) {
    }
}
