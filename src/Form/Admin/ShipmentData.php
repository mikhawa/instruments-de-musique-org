<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Saisie de l'expédition : transporteur et numéro de suivi (normalisé et validé par ShipmentDetails).
 */
final class ShipmentData
{
    #[Assert\NotNull(message: 'Choisissez un transporteur.')]
    public ?Carrier $carrier = null;

    #[Assert\NotBlank(message: 'Saisissez le numéro de suivi.')]
    #[Assert\Length(max: 64)]
    public ?string $trackingNumber = null;

    #[Assert\Callback]
    public function validateTrackingNumber(ExecutionContextInterface $context): void
    {
        if (null === $this->carrier || null === $this->trackingNumber || '' === trim($this->trackingNumber)) {
            return;
        }

        try {
            new ShipmentDetails($this->carrier, $this->trackingNumber);
        } catch (\InvalidArgumentException $e) {
            $context->buildViolation($e->getMessage())->atPath('trackingNumber')->addViolation();
        }
    }

    public function toDetails(): ShipmentDetails
    {
        if (null === $this->carrier || null === $this->trackingNumber) {
            throw new \LogicException('Données d\'expédition incomplètes.');
        }

        return ShipmentDetails::fromInput($this->carrier, $this->trackingNumber);
    }
}
