<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Instrument;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Instrument>
 */
final class InstrumentFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Instrument::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'slug' => 'instrument-'.self::faker()->unique()->numberBetween(1, 1_000_000),
            'name' => self::faker()->words(2, true),
            'family' => InstrumentFamilyFactory::new(),
            'isPublished' => true,
        ];
    }
}
