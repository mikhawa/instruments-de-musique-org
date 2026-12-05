<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Confirmation de commande : adresses choisies et total TTC affiché (prix affiché = prix commandé).
 */
final readonly class PlaceOrderPayload
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: [Assert\Uuid::V7_MONOTONIC])]
        public string $shipping = '',
        #[Assert\Uuid(versions: [Assert\Uuid::V7_MONOTONIC])]
        public ?string $billing = null,
        #[Assert\Positive]
        public int $expectedTotalInclVatInCents = 0,
    ) {
    }
}
