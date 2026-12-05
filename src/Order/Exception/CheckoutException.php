<?php

declare(strict_types=1);

namespace App\Order\Exception;

/**
 * Erreur métier du passage de commande, affichable au client (flash).
 */
abstract class CheckoutException extends \RuntimeException
{
    /**
     * @return list<string>
     */
    public function getUserMessages(): array
    {
        return [$this->getMessage()];
    }
}
