<?php

declare(strict_types=1);

namespace App\Order\Exception;

/**
 * Le panier a été corrigé (produit épuisé, dépublié ou quantité ramenée au stock) : le client doit le revoir.
 */
final class CartChangedException extends CheckoutException
{
    /**
     * @param list<string> $messages messages d'ajustement de CartService::getAdjustments()
     */
    public function __construct(private readonly array $messages)
    {
        parent::__construct('Votre panier a été modifié : vérifiez-le avant de commander.');
    }

    public function getUserMessages(): array
    {
        return [] === $this->messages ? [$this->getMessage()] : $this->messages;
    }
}
