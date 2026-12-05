<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Payment\PaymentResult;
use App\Payment\PaymentStatus;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Enregistre le paiement sur la commande pendant la transition « pay » (le marquage est encore « pending_payment »).
 * Sans paiement réussi pour cette commande dans le contexte, la transition échoue : aucune commande payée sans trace.
 */
final class OrderPaymentRecorder implements EventSubscriberInterface
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'workflow.order_process.transition.pay' => 'recordPayment',
        ];
    }

    public function recordPayment(TransitionEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        $result = $event->getContext()[PaymentResult::CONTEXT_KEY] ?? null;
        if (!$result instanceof PaymentResult
            || PaymentStatus::Succeeded !== $result->status
            || !$result->orderId->equals($order->getId())
        ) {
            throw new \LogicException('La transition « pay » exige un paiement réussi pour cette commande.');
        }

        if ($result->amountInCents !== $order->getTotalInclVatInCents() || 'EUR' !== $result->currency) {
            throw new \LogicException('Le montant ou la devise du paiement ne correspond pas à la commande.');
        }

        $order->recordPayment($result->gateway, $result->transactionReference, $this->clock->now());
    }
}
