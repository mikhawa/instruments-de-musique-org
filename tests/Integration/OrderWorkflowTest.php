<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\PaymentResult;
use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use App\Tests\Support\Construction;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;

/**
 * OrderWorkflow (point d'entrée des transitions) avec la base : transaction, numérotation, gardes.
 */
final class OrderWorkflowTest extends IntegrationTestCase
{
    private function workflow(): OrderWorkflow
    {
        return self::getContainer()->get(OrderWorkflow::class);
    }

    private function annee(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Brussels')))->format('Y');
    }

    private function dernierNumero(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COALESCE(MAX(last_number), 0) FROM order_sequence');
    }

    private function relire(Order $order): Order
    {
        $id = $order->getId();
        $this->em()->clear();

        return $this->em()->find(Order::class, $id) ?? self::fail('Commande introuvable.');
    }

    public function testApplyHorsTransactionLeveUneLogicException(): void
    {
        $order = $this->persistOrder();

        try {
            $this->workflow()->apply($order, OrderTransition::Checkout);
            self::fail('LogicException attendue hors transaction.');
        } catch (\LogicException) {
            self::assertSame(OrderStatus::Cart, $order->getStatus(), 'Le statut ne doit pas changer.');
            self::assertSame(0, $this->dernierNumero(), 'Aucun numéro ne doit être consommé.');
        }
    }

    public function testCheckoutPasseEnAttenteDePaiementAvecUneReference(): void
    {
        $order = $this->persistOrder();

        $this->workflow()->transition($order, OrderTransition::Checkout);

        $relue = $this->relire($order);
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertSame(sprintf('CMD-%s-000001', $this->annee()), $relue->getReference());
    }

    public function testDeuxCommandesRecoiventDesNumerosConsecutifs(): void
    {
        $premiere = $this->persistOrder();
        $seconde = $this->persistOrder();

        $this->workflow()->transition($premiere, OrderTransition::Checkout);
        $this->workflow()->transition($seconde, OrderTransition::Checkout);

        self::assertSame(sprintf('CMD-%s-000001', $this->annee()), $premiere->getReference());
        self::assertSame(sprintf('CMD-%s-000002', $this->annee()), $seconde->getReference());
    }

    public function testCommandeSansPortBloqueeParLaGardeSansConsommerDeNumero(): void
    {
        $order = new Order(UserFactory::createOne(), Construction::snapshot(), Construction::snapshot());
        OrderItem::fromProduct($order, ProductFactory::createOne(), 1);
        $this->em()->persist($order);
        $this->em()->flush();

        try {
            $this->workflow()->transition($order, OrderTransition::Checkout);
            self::fail('NotEnabledTransitionException attendue.');
        } catch (NotEnabledTransitionException) {
            self::assertSame(OrderStatus::Cart, $order->getStatus());
            self::assertNull($order->getReference());
            self::assertSame(0, $this->dernierNumero(), 'La garde bloque avant l\'attribution : aucun numéro consommé.');
        }
    }

    public function testAnnulationConserveLaReference(): void
    {
        $order = $this->persistOrder();
        $this->workflow()->transition($order, OrderTransition::Checkout);
        $reference = $order->getReference();

        $this->workflow()->transition($order, OrderTransition::Cancel);

        $relue = $this->relire($order);
        self::assertSame(OrderStatus::Cancelled, $relue->getStatus());
        self::assertSame($reference, $relue->getReference(), 'Le numéro est conservé après annulation.');
        self::assertNotNull($reference);
    }

    public function testPaiementExpeditionPuisRemboursementEnchaines(): void
    {
        $order = $this->persistOrder();

        foreach ([OrderTransition::Checkout, OrderTransition::Pay, OrderTransition::Ship, OrderTransition::Refund] as $transition) {
            $contexte = OrderTransition::Pay === $transition
                ? [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-TEST-'.new Ulid(), $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]
                : (OrderTransition::Ship === $transition
                    ? [ShipmentDetails::CONTEXT_KEY => new ShipmentDetails(Carrier::Colissimo, 'TEST0000001')]
                    : []);
            $this->workflow()->transition($order, $transition, $contexte);
        }

        self::assertSame(OrderStatus::Refunded, $this->relire($order)->getStatus());
    }

    public function testTransitionRefuseeLeveUneExceptionDepuisLaTransaction(): void
    {
        $order = $this->persistOrder();

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->transition($order, OrderTransition::Ship);
    }

    public function testEnabledTransitionsDepuisAttenteDePaiement(): void
    {
        $order = $this->persistOrder();
        $this->workflow()->transition($order, OrderTransition::Checkout);

        self::assertEqualsCanonicalizing([OrderTransition::Pay, OrderTransition::Cancel], $this->workflow()->enabledTransitions($order));
    }
}
