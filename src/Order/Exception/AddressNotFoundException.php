<?php

declare(strict_types=1);

namespace App\Order\Exception;

/**
 * Adresse inconnue ou appartenant à un autre client (le contrôleur la convertit en 404).
 */
final class AddressNotFoundException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Adresse introuvable.');
    }
}
