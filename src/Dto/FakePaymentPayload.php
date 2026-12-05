<?php

declare(strict_types=1);

namespace App\Dto;

use App\Payment\Fake\FakePaymentScenario;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Scénario choisi sur la page de la passerelle factice.
 */
final readonly class FakePaymentPayload
{
    public function __construct(
        #[Assert\NotNull]
        public ?FakePaymentScenario $scenario = null,
    ) {
    }
}
