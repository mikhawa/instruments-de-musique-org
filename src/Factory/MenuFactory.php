<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Menu;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Menu>
 */
final class MenuFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Menu::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'slug' => 'menu-'.self::faker()->unique()->numberBetween(1, 1_000_000),
            'name' => self::faker()->words(2, true),
            'isPublished' => true,
        ];
    }
}
