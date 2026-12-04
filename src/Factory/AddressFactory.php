<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Address;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Address>
 */
final class AddressFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Address::class;
    }

    protected function defaults(): array|callable
    {
        return [
            'user' => UserFactory::new(),
            'label' => 'Domicile',
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'line1' => '12 rue de la Musique',
            'postalCode' => '1000',
            'city' => 'Bruxelles',
            'countryCode' => 'BE',
        ];
    }
}
