<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ShippingRate;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Seuil de sous-total HT et prix de port HT en centimes (int).
 *
 * @extends PersistentObjectFactory<ShippingRate>
 */
final class ShippingRateFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ShippingRate::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'zone' => ShippingZoneFactory::new(),
            'minItemsTotalExclVatInCents' => 0,
            'priceExclVatInCents' => 990,
        ];
    }
}
