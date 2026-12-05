<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Order\CancellationResult;
use App\Order\CustomerOrderCanceller;
use App\Tests\Support\IntegrationTestCase;

final class CustomerOrderCancellerTest extends IntegrationTestCase
{
    private function canceller(): CustomerOrderCanceller
    {
        return self::getContainer()->get(CustomerOrderCanceller::class);
    }

    private function statutEnBase(Order $order): string
    {
        return (string) $this->connection()->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]);
    }

    public function testCommandeEnAttenteEstAnnuleeAvecSaReference(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $reference = $order->getReference();

        $resultat = $this->canceller()->cancel($order);

        self::assertSame(CancellationResult::Cancelled, $resultat);
        self::assertSame('cancelled', $this->statutEnBase($order), 'Le statut est relu en base.');
        self::assertSame($reference, $order->getReference());
        self::assertNotNull($reference);
    }

    public function testCommandeDejaAnnuleeNeChangePas(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Cancelled);
        $miseAJour = $this->connection()->fetchOne('SELECT updated_at FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]);

        $resultat = $this->canceller()->cancel($order);

        self::assertSame(CancellationResult::AlreadyCancelled, $resultat);
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame($miseAJour, $this->connection()->fetchOne('SELECT updated_at FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]));
    }

    public function testCommandesPayeeExpedieeOuRembourseeNonAnnulables(): void
    {
        foreach ([OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded] as $etat) {
            $order = $this->passerCommande(null, $etat);

            $resultat = $this->canceller()->cancel($order);

            self::assertSame(CancellationResult::NotCancellable, $resultat, sprintf('« %s » ne doit pas être annulable.', $etat->value));
            self::assertSame($etat->value, $this->statutEnBase($order), 'Le statut reste inchangé.');
        }
    }

    public function testLEntityManagerResteOuvertApresUnRefus(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        $this->canceller()->cancel($order);

        self::assertTrue($this->em()->isOpen(), 'Un refus métier ne doit pas fermer l\'EntityManager (ORM 3).');
    }
}
