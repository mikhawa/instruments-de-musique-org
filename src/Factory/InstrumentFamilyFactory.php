<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\InstrumentFamily;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<InstrumentFamily>
 */
final class InstrumentFamilyFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return InstrumentFamily::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'slug' => 'famille-'.self::faker()->unique()->numberBetween(1, 1_000_000),
            'name' => self::faker()->words(2, true),
            'isPublished' => true,
        ];
    }
}
