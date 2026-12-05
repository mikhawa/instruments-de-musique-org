<?php

declare(strict_types=1);

namespace App\Inventory;

/**
 * Rupture constatée sur une ligne de commande au moment du paiement.
 */
final readonly class StockShortage
{
    public function __construct(
        public string $productName,
        public ?string $productSlug,
        public int $requested,
        public int $available,
    ) {
    }

    public function message(): string
    {
        if (null === $this->productSlug) {
            return \sprintf('%s n\'est plus en vente.', $this->productName);
        }

        return \sprintf('%s : %d demandé(s), %d disponible(s).', $this->productName, $this->requested, $this->available);
    }
}
