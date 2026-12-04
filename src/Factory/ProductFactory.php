<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Prix HT en centimes (int), taux de TVA en points de base.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Product::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'slug' => 'produit-'.self::faker()->unique()->numberBetween(1, 1_000_000),
            'name' => self::faker()->words(3, true),
            'priceExclVatInCents' => self::faker()->numberBetween(500, 500_000),
            'vatRateBasisPoints' => 2100,
            'stock' => 10,
            'isPublished' => true,
        ];
    }
}
