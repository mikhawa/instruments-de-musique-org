<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ShippingZoneCountry;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<ShippingZoneCountry>
 */
final class ShippingZoneCountryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ShippingZoneCountry::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'countryCode' => 'BE',
            'zone' => ShippingZoneFactory::new(),
        ];
    }
}
