<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Inventory\StockShortage;

/**
 * Résultat du traitement d'un paiement : issue, commande concernée et ruptures éventuelles.
 */
final readonly class PaymentHandling
{
    /**
     * @param list<StockShortage> $shortages
     */
    public function __construct(
        public PaymentOutcome $outcome,
        public ?Order $order,
        public array $shortages = [],
    ) {
    }
}
