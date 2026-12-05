<?php

declare(strict_types=1);

namespace App\Shipping;

use App\Repository\ShippingRateRepository;
use App\Repository\ShippingZoneCountryRepository;

/**
 * Calcule le port HT : zone du pays de livraison, puis tarif au plus grand seuil <= total HT des lignes.
 */
final class ShippingCostCalculator
{
    public function __construct(
        private readonly ShippingZoneCountryRepository $zoneCountries,
        private readonly ShippingRateRepository $rates,
    ) {
    }

    /**
     * @throws UndeliverableCountryException si le pays n'appartient à aucune zone ou si la zone n'a aucun tarif applicable
     */
    public function priceExclVatFor(string $countryCode, int $itemsTotalExclVatInCents): int
    {
        $countryCode = strtoupper($countryCode);
        $zone = $this->zoneCountries->find($countryCode)?->getZone();
        if (null === $zone) {
            throw UndeliverableCountryException::forCountry($countryCode);
        }

        $rate = $this->rates->findApplicable($zone, $itemsTotalExclVatInCents);
        if (null === $rate) {
            throw UndeliverableCountryException::forCountry($countryCode);
        }

        return (int) $rate->getPriceExclVatInCents();
    }

    /**
     * Le pays est-il livrable : zone existante et tarif applicable dès un total HT de 0 ?
     */
    public function isDeliverable(string $countryCode): bool
    {
        try {
            $this->priceExclVatFor($countryCode, 0);
        } catch (UndeliverableCountryException) {
            return false;
        }

        return true;
    }
}
