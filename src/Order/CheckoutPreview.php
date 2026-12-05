<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Address;
use App\Entity\Order;

/**
 * Aperçu d'une commande : commande en mémoire (non persistée) et adresses choisies.
 */
final readonly class CheckoutPreview
{
    public function __construct(
        public Order $order,
        public Address $shipping,
        public Address $billing,
    ) {
    }
}
