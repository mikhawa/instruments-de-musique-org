<?php

declare(strict_types=1);

namespace App\Cart;

/**
 * Totaux du panier : sommes des montants de ligne (centimes), sans frais de port.
 */
final readonly class CartTotals
{
    public function __construct(
        public int $totalExclVatInCents = 0,
        public int $vatInCents = 0,
        public int $totalInclVatInCents = 0,
        public int $itemCount = 0,
    ) {
    }
}
