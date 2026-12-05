<?php

declare(strict_types=1);

namespace App\Order;

use App\Cart\CartLine;
use App\Entity\Address;
use App\Entity\Embeddable\AddressSnapshot;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\User;
use App\Order\Exception\EmptyCartException;
use App\Shipping\ShippingCostCalculator;
use App\Shipping\UndeliverableCountryException;

/**
 * Construit en mémoire une commande au statut « cart » (non persistée) : même code pour le récapitulatif et la confirmation.
 */
final class OrderBuilder
{
    public function __construct(private readonly ShippingCostCalculator $shipping)
    {
    }

    /**
     * @param list<CartLine> $lines
     *
     * @throws EmptyCartException
     * @throws UndeliverableCountryException
     */
    public function build(User $user, Address $shipping, Address $billing, array $lines): Order
    {
        if ([] === $lines) {
            throw new EmptyCartException();
        }

        $order = new Order($user, AddressSnapshot::fromAddress($shipping), AddressSnapshot::fromAddress($billing));

        $itemsTotalExclVat = 0;
        foreach ($lines as $line) {
            $item = OrderItem::fromProduct($order, $line->product, $line->quantity);
            $itemsTotalExclVat += $item->getLineTotalExclVatInCents();
        }

        $order->applyShipping($this->shipping->priceExclVatFor((string) $shipping->getCountryCode(), $itemsTotalExclVat));

        return $order;
    }
}
