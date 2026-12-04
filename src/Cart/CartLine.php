<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Product;
use App\Pricing\Vat;

/**
 * Ligne du panier : montants en centimes, calculés comme ceux d'un OrderItem (TVA arrondie par ligne).
 */
final readonly class CartLine
{
    public int $unitPriceExclVatInCents;
    public int $vatRateBasisPoints;
    public int $lineTotalExclVatInCents;
    public int $lineVatInCents;
    public int $lineTotalInclVatInCents;

    public function __construct(
        public Product $product,
        public int $quantity,
    ) {
        $this->unitPriceExclVatInCents = (int) $product->getPriceExclVatInCents();
        $this->vatRateBasisPoints = $product->getVatRateBasisPoints();
        $this->lineTotalExclVatInCents = $this->unitPriceExclVatInCents * $quantity;
        $this->lineVatInCents = Vat::amount($this->lineTotalExclVatInCents, $this->vatRateBasisPoints);
        $this->lineTotalInclVatInCents = $this->lineTotalExclVatInCents + $this->lineVatInCents;
    }
}
