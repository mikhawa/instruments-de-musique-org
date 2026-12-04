<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\MenuItem;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Exactement une cible (famille, instrument ou URL) : ici l'URL libre par défaut ; fournir `targetFamily`
 * ou `targetInstrument` (et `url` => null) pour une autre cible.
 *
 * @extends PersistentObjectFactory<MenuItem>
 */
final class MenuItemFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return MenuItem::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'menu' => MenuFactory::new(),
            'label' => 'Contact',
            'url' => '/contact',
            'position' => 0,
            'isPublished' => true,
        ];
    }
}
