<?php

declare(strict_types=1);

namespace App\Order\Exception;

/**
 * Le total recalculé diffère du total affiché au client : aucune commande n'est créée.
 */
final class PriceChangedException extends CheckoutException
{
    public function __construct()
    {
        parent::__construct('Le montant de votre commande a changé : vérifiez le récapitulatif.');
    }
}
