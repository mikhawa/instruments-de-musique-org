<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\EventSubscriber\OrderWorkflowGuardSubscriber;
use App\Tests\Support\Construction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;

final class OrderWorkflowGuardSubscriberTest extends TestCase
{
    private function evenement(Order $order, string $transition, string $de, string $vers): GuardEvent
    {
        return new GuardEvent($order, new Marking([$de => 1]), new Transition($transition, $de, $vers));
    }

    private function commandeComplete(): Order
    {
        $order = Construction::order();
        OrderItem::fromProduct($order, Construction::product(), 1);
        $order->applyShipping(500);

        return $order;
    }

    public function testCheckoutBloqueSansPort(): void
    {
        $order = Construction::order();
        OrderItem::fromProduct($order, Construction::product(), 1);
        $evenement = $this->evenement($order, 'checkout', 'cart', 'pending_payment');

        (new OrderWorkflowGuardSubscriber())->guardCheckout($evenement);

        self::assertTrue($evenement->isBlocked(), 'Une commande sans port ne peut pas passer en attente de paiement.');
    }

    public function testCheckoutBloqueSansLigne(): void
    {
        $evenement = $this->evenement(Construction::order(), 'checkout', 'cart', 'pending_payment');

        (new OrderWorkflowGuardSubscriber())->guardCheckout($evenement);

        self::assertTrue($evenement->isBlocked(), 'Une commande vide ne peut pas passer en attente de paiement.');
    }

    public function testCheckoutNonBloqueePourUneCommandeComplete(): void
    {
        $evenement = $this->evenement($this->commandeComplete(), 'checkout', 'cart', 'pending_payment');

        (new OrderWorkflowGuardSubscriber())->guardCheckout($evenement);

        self::assertFalse($evenement->isBlocked(), 'Une commande complète (lignes et port) doit pouvoir être validée.');
    }

    public function testPayBloqueSiLesAdressesSontAnonymisees(): void
    {
        $order = $this->commandeComplete();
        $order->anonymizeAddresses(new \DateTimeImmutable());
        $evenement = $this->evenement($order, 'pay', 'pending_payment', 'paid');

        (new OrderWorkflowGuardSubscriber())->guardPay($evenement);

        self::assertTrue($evenement->isBlocked(), 'Une commande aux adresses anonymisées ne peut plus être payée.');
    }

    public function testPayNonBloqueSiLesAdressesSontIntactes(): void
    {
        $evenement = $this->evenement($this->commandeComplete(), 'pay', 'pending_payment', 'paid');

        (new OrderWorkflowGuardSubscriber())->guardPay($evenement);

        self::assertFalse($evenement->isBlocked(), 'Le paiement doit rester possible avec des adresses intactes.');
    }

    public function testShipBloqueSiLesAdressesSontAnonymisees(): void
    {
        $commande = $this->commandeComplete();
        $commande->anonymizeAddresses(new \DateTimeImmutable('2036-01-01'));
        $evenement = $this->evenement($commande, 'ship', 'paid', 'shipped');

        (new OrderWorkflowGuardSubscriber())->guardShip($evenement);

        self::assertTrue($evenement->isBlocked());
    }

    public function testShipNonBloqueSiLesAdressesSontIntactes(): void
    {
        $evenement = $this->evenement($this->commandeComplete(), 'ship', 'paid', 'shipped');

        (new OrderWorkflowGuardSubscriber())->guardShip($evenement);

        self::assertFalse($evenement->isBlocked());
    }

    public function testLeSubscriberEcouteLesTroisGardes(): void
    {
        self::assertSame(
            ['workflow.order_process.guard.checkout', 'workflow.order_process.guard.pay', 'workflow.order_process.guard.ship'],
            array_keys(OrderWorkflowGuardSubscriber::getSubscribedEvents()),
        );
    }
}
