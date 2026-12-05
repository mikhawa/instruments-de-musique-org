<?php

declare(strict_types=1);

namespace App\Address;

/**
 * Le carnet d'adresses a atteint sa taille maximale.
 */
final class AddressBookFullException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Vous ne pouvez pas enregistrer plus de '.AddressBook::MAX_ADDRESSES.' adresses.');
    }
}
