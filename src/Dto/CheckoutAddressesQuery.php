<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adresses choisies au passage de commande (query string du récapitulatif).
 */
final readonly class CheckoutAddressesQuery
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Uuid(versions: [Assert\Uuid::V7_MONOTONIC])]
        public string $shipping = '',
        #[Assert\Uuid(versions: [Assert\Uuid::V7_MONOTONIC])]
        public ?string $billing = null,
    ) {
    }
}
