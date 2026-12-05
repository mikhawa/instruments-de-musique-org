<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Order\OrderReferenceGenerator;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\EnterEvent;

/**
 * Attribue le numéro « CMD-AAAA-NNNNNN » à l'entrée dans « pending_payment », dans la transaction de la transition.
 */
final class OrderReferenceSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderReferenceGenerator $generator,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.enter.pending_payment' => 'assignReference',
        ];
    }

    public function assignReference(EnterEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $order->assignReference($this->generator->next($this->clock->now()));
    }
}
