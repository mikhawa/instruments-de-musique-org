<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * Gardes du workflow « order_process » : commande prête au checkout, commande purgée non payable.
 */
final class OrderWorkflowGuardSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.guard.checkout' => 'guardCheckout',
            'workflow.order_process.guard.pay' => 'guardPay',
            'workflow.order_process.guard.ship' => 'guardShip',
        ];
    }

    public function guardCheckout(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order && !$order->isReadyForCheckout()) {
            $event->setBlocked(true, 'La commande doit contenir au moins une ligne et des frais de port.');
        }
    }

    /**
     * Filet de sécurité RGPD : une commande dont les adresses sont anonymisées ne peut plus être payée.
     */
    public function guardPay(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order && null !== $order->getAddressesAnonymizedAt()) {
            $event->setBlocked(true, 'Les adresses de cette commande ont été anonymisées : elle ne peut plus être payée.');
        }
    }

    /**
     * Une commande dont les adresses sont anonymisées n'a plus d'adresse de livraison : elle ne peut plus être expédiée.
     */
    public function guardShip(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order && null !== $order->getAddressesAnonymizedAt()) {
            $event->setBlocked(true, 'Les adresses de cette commande ont été anonymisées : elle ne peut plus être expédiée.');
        }
    }
}
