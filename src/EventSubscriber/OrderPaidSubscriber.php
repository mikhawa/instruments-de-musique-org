<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Inventory\StockKeeper;
use App\Mailer\OrderConfirmationMailer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Effets du paiement, dans la transaction de « pay » : décrémentation du stock puis email de confirmation
 * (mis en file dans le transport async Doctrine, donc annulé avec la transaction). Aucune exception rattrapée.
 */
final class OrderPaidSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly StockKeeper $stock,
        private readonly OrderConfirmationMailer $mailer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.completed.pay' => [
                ['withdrawStock', 10],
                ['sendConfirmation', 0],
            ],
        ];
    }

    public function withdrawStock(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $this->stock->withdraw($order);
        }
    }

    public function sendConfirmation(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $this->mailer->send($order);
        }
    }
}
