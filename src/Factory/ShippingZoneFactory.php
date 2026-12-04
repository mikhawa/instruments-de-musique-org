<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\ShippingZone;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<ShippingZone>
 */
final class ShippingZoneFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return ShippingZone::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'name' => 'Zone '.self::faker()->unique()->numberBetween(1, 1_000_000),
            'position' => 0,
        ];
    }
}
