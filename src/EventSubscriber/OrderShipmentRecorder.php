<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Shipping\ShipmentDetails;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Enregistre l'expédition sur la commande pendant la transition « ship » (le marquage est encore « paid »).
 * Sans informations d'expédition dans le contexte, la transition échoue.
 */
final class OrderShipmentRecorder implements EventSubscriberInterface
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.transition.ship' => 'recordShipment',
        ];
    }

    public function recordShipment(TransitionEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $details = $event->getContext()[ShipmentDetails::CONTEXT_KEY] ?? null;
        if (!$details instanceof ShipmentDetails) {
            throw new \LogicException('La transition « ship » exige les informations d\'expédition.');
        }

        $order->recordShipment($details->carrier, $details->trackingNumber, $this->clock->now());
    }
}
