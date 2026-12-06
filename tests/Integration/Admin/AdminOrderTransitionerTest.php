<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Admin\AdminOrderTransitioner;
use App\Admin\AdminTransitionResult;
use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use App\Tests\Support\IntegrationTestCase;

final class AdminOrderTransitionerTest extends IntegrationTestCase
{
    private function transitioner(): AdminOrderTransitioner
    {
        return self::getContainer()->get(AdminOrderTransitioner::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function ligne(Order $order): array
    {
        return $this->connection()->fetchAssociative('SELECT status, carrier, tracking_number, shipped_at FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]) ?: self::fail('Commande introuvable.');
    }

    public function testExpeditionDepuisPayee(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        $resultat = $this->transitioner()->ship($order, new ShipmentDetails(Carrier::Bpost, 'ab 1234 cd'), UserFactory::createOne());

        self::assertSame(AdminTransitionResult::Applied, $resultat);
        $ligne = $this->ligne($order);
        self::assertSame('shipped', $ligne['status']);
        self::assertSame('bpost', $ligne['carrier']);
        self::assertSame('AB1234CD', $ligne['tracking_number']);
        self::assertNotNull($ligne['shipped_at']);
    }

    public function testExpeditionSansAdministrateurPourLaDemo(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        self::assertSame(AdminTransitionResult::Applied, $this->transitioner()->ship($order, new ShipmentDetails(Carrier::Colissimo, 'DEMO0000000001FR'), null));
    }

    public function testExpeditionRefuseeDepuisEnAttente(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);

        $resultat = $this->transitioner()->ship($order, new ShipmentDetails(Carrier::Dhl, 'DHL12345'), UserFactory::createOne());

        self::assertSame(AdminTransitionResult::NotAllowed, $resultat);
        self::assertSame('pending_payment', $this->ligne($order)['status']);
        self::assertNull($this->ligne($order)['carrier']);
    }

    public function testExpeditionRefuseeSurAdressesAnonymisees(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $order->anonymizeAddresses(new \DateTimeImmutable());
        $this->em()->flush();

        $resultat = $this->transitioner()->ship($order, new ShipmentDetails(Carrier::Ups, 'UPS12345'), UserFactory::createOne());

        self::assertSame(AdminTransitionResult::NotAllowed, $resultat);
        self::assertSame('paid', $this->ligne($order)['status']);
    }

    public function testAnnulationDepuisEnAttente(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);

        $resultat = $this->transitioner()->cancel($order, UserFactory::createOne());

        self::assertSame(AdminTransitionResult::Applied, $resultat);
        self::assertSame('cancelled', $this->ligne($order)['status']);
    }

    public function testAnnulationRefuseeDepuisPayee(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        $resultat = $this->transitioner()->cancel($order, UserFactory::createOne());

        self::assertSame(AdminTransitionResult::NotAllowed, $resultat);
        self::assertSame('paid', $this->ligne($order)['status']);
    }

    public function testCanShipEtCanCancel(): void
    {
        $payee = $this->passerCommande(null, OrderStatus::Paid);
        $attente = $this->passerCommande(null, OrderStatus::PendingPayment);

        self::assertTrue($this->transitioner()->canShip($payee));
        self::assertFalse($this->transitioner()->canCancel($payee));
        self::assertTrue($this->transitioner()->canCancel($attente));
        self::assertFalse($this->transitioner()->canShip($attente));
    }

    public function testLEntityManagerResteOuvertApresUnRefus(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        $this->transitioner()->cancel($order, UserFactory::createOne());

        self::assertTrue($this->em()->isOpen());
    }

    public function testExpeditionSansDetailsLeveUneLogicException(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        try {
            self::getContainer()->get(OrderWorkflow::class)->transition($order, OrderTransition::Ship);
            self::fail('Une LogicException était attendue.');
        } catch (\LogicException) {
        }

        $this->em()->clear();
        self::assertSame('paid', $this->ligne($order)['status']);
    }
}
