<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Mailer\OrderShippedMailer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Email d'expédition, mis en file dans la transaction de « ship » (annulé avec elle). Aucune exception rattrapée.
 */
final class OrderShippedSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderShippedMailer $mailer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.ship' => 'sendShippingNotice'];
    }

    public function sendShippingNotice(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $this->mailer->send($order);
        }
    }
}
