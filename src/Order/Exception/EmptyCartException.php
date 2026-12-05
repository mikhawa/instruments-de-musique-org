<?php

declare(strict_types=1);

namespace App\Order\Exception;

final class EmptyCartException extends CheckoutException
{
    public function __construct()
    {
        parent::__construct('Votre panier est vide.');
    }
}
