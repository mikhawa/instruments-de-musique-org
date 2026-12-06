<?php

declare(strict_types=1);

namespace App\Shipping;

/**
 * Informations d'expédition transmises à la transition « ship » (clé de contexte `shipment`).
 */
final readonly class ShipmentDetails
{
    public const CONTEXT_KEY = 'shipment';

    private const TRACKING_PATTERN = '/^[A-Z0-9][A-Z0-9-]{3,39}$/';

    public string $trackingNumber;

    /**
     * @throws \InvalidArgumentException si le numéro de suivi est invalide
     */
    public function __construct(
        public Carrier $carrier,
        string $trackingNumber,
    ) {
        $normalise = strtoupper((string) preg_replace('/\s+/u', '', $trackingNumber));
        if (1 !== preg_match(self::TRACKING_PATTERN, $normalise)) {
            throw new \InvalidArgumentException('Le numéro de suivi doit compter de 4 à 40 caractères (lettres, chiffres, tirets).');
        }
        $this->trackingNumber = $normalise;
    }

    public static function fromInput(Carrier $carrier, string $trackingNumber): self
    {
        return new self($carrier, $trackingNumber);
    }
}
