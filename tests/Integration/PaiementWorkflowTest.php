<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\PaymentResult;
use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\LitLesEmailsEnFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;

/**
 * Transition « pay » appelée directement sur le workflow : contexte exigé, effets de completed.pay, transitions refusées.
 */
final class PaiementWorkflowTest extends IntegrationTestCase
{
    use LitLesEmailsEnFile;

    private function workflow(): OrderWorkflow
    {
        return self::getContainer()->get(OrderWorkflow::class);
    }

    private function statutEnBase(Order $order): string
    {
        return (string) $this->connection()->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]);
    }

    public function testPaySansContexteEstRefuseEtLaCommandeResteEnAttente(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);

        try {
            $this->workflow()->transition($order, OrderTransition::Pay);
            self::fail('Une commande ne doit jamais devenir payée sans trace du paiement.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('paiement réussi', $e->getMessage());
        }

        self::assertSame('pending_payment', $this->statutEnBase($order), 'Rollback complet.');
        self::assertSame(10, (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testPayAvecLePaiementDUneAutreCommandeEstRefuse(): void
    {
        $order = $this->passerCommande();

        $this->expectException(\LogicException::class);
        $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-AUTRE', Uuid::v7(), 100, 'EUR')]);
    }

    public function testPayAvecUnPaiementRefuseOuAbandonneEstRefuse(): void
    {
        foreach ([PaymentResult::declined(...), PaymentResult::abandoned(...)] as $fabrique) {
            $order = $this->passerCommande();
            try {
                $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => $fabrique('fake', 'FAKE-KO-'.$order->getId()->toRfc4122(), $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);
                self::fail('Seul un paiement réussi peut payer la commande.');
            } catch (\LogicException) {
                self::assertSame('pending_payment', $this->statutEnBase($order));
            }
            // Le rollback ferme l'EntityManager : on le rouvre pour la commande suivante.
            self::getContainer()->get('doctrine')->resetManager();
        }
    }

    public function testPayAvecUnContexteQuiNEstPasUnPaymentResultEstRefuse(): void
    {
        $order = $this->passerCommande();

        $this->expectException(\LogicException::class);
        $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => 'succes']);
    }

    public function testCompletedPayDecrementeLeStockEtMetUnEmailEnFileDansLaMemeTransaction(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);

        $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-DIRECT', $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);

        self::assertSame('paid', $this->statutEnBase($order));
        self::assertSame('FAKE-DIRECT', $order->getPaymentReference());
        self::assertSame(7, (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]));
        self::assertSame(1, $this->nombreDEmailsEnFile());
    }

    public function testApplyRefuseLesCleDeContexteWorkflowDisable(): void
    {
        $order = $this->passerCommande();

        $this->em()->wrapInTransaction(function () use ($order): void {
            try {
                $this->workflow()->apply($order, OrderTransition::Pay, [
                    PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-SAUT', $order->getId(), $order->getTotalInclVatInCents(), 'EUR'),
                    'workflow_disable_listeners' => true,
                ]);
                self::fail('workflow_disable_* sauterait le stock et l\'email : il doit être refusé.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('workflow_disable_listeners', $e->getMessage());
            }
        });

        self::assertSame('pending_payment', $this->statutEnBase($order));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testTransitionRefuseAussiLesCleWorkflowDisable(): void
    {
        $order = $this->passerCommande();

        $this->expectException(\LogicException::class);
        $this->workflow()->transition($order, OrderTransition::Cancel, ['workflow_disable_notification' => true]);
    }

    /**
     * @return iterable<string, array{OrderStatus, OrderTransition}>
     */
    public static function transitionsRefusees(): iterable
    {
        yield 'expédier depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Ship];
        yield 'rembourser depuis pending_payment' => [OrderStatus::PendingPayment, OrderTransition::Refund];
        yield 'annuler depuis paid' => [OrderStatus::Paid, OrderTransition::Cancel];
        yield 'annuler depuis shipped' => [OrderStatus::Shipped, OrderTransition::Cancel];
        yield 'payer depuis paid' => [OrderStatus::Paid, OrderTransition::Pay];
        yield 'payer depuis cancelled' => [OrderStatus::Cancelled, OrderTransition::Pay];
        yield 'payer depuis refunded' => [OrderStatus::Refunded, OrderTransition::Pay];
    }

    #[DataProvider('transitionsRefusees')]
    public function testTransitionsRefuseesParLeWorkflow(OrderStatus $depart, OrderTransition $transition): void
    {
        $order = $this->passerCommande(null, $depart);

        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->transition($order, $transition, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-REFUS', $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);
    }

    public function testExpedierUneCommandePayeeNeChangeLeStockNiNEnvoieQueLEmailDExpedition(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::Paid, $produit, 2);
        $emails = $this->nombreDEmailsEnFile();

        $this->workflow()->transition($order, OrderTransition::Ship, [ShipmentDetails::CONTEXT_KEY => new ShipmentDetails(Carrier::Colissimo, 'TEST0000002')]);

        self::assertSame('shipped', $this->statutEnBase($order));
        self::assertSame(8, (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]));
        self::assertSame($emails + 1, $this->nombreDEmailsEnFile(), 'Seul l\'email d\'expédition est mis en file.');
    }

    public function testLeRemboursementNeRestitueNiLeStockNiNEnvoieDEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::Paid, $produit, 2);
        $emails = $this->nombreDEmailsEnFile();

        $this->workflow()->transition($order, OrderTransition::Refund);

        self::assertSame('refunded', $this->statutEnBase($order));
        self::assertSame(8, (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]), 'Hors périmètre : pas de restitution de stock.');
        self::assertSame($emails, $this->nombreDEmailsEnFile());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function paiementsIncoherents(): iterable
    {
        yield 'montant supérieur de 1 centime' => [1, 'EUR'];
        yield 'montant inférieur de 1 centime' => [-1, 'EUR'];
        yield 'devise USD' => [0, 'USD'];
    }

    #[DataProvider('paiementsIncoherents')]
    public function testPayAvecMontantOuDeviseIncoherentsEstRefuseEtAnnuleTout(int $ecart, string $devise): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);
        $resultat = PaymentResult::succeeded('fake', 'FAKE-INCOHERENT', $order->getId(), $order->getTotalInclVatInCents() + $ecart, $devise);

        try {
            $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => $resultat]);
            self::fail('Un paiement dont le montant ou la devise diffère de la commande doit être refusé.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('montant ou la devise', $e->getMessage());
        }

        self::assertSame('pending_payment', $this->statutEnBase($order), 'La commande reste en attente de paiement.');
        self::assertNull($this->connection()->fetchOne('SELECT paid_at FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]), 'Pas de date de paiement.');
        self::assertNull($this->connection()->fetchOne('SELECT payment_reference FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]), 'Pas de référence de paiement.');
        self::assertSame(10, (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]), 'Stock intact.');
        self::assertSame(0, $this->nombreDEmailsEnFile(), 'Aucun email.');
    }

    public function testPayAvecLeMontantExactEtEurReussit(): void
    {
        $order = $this->passerCommande();

        $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-EXACT', $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);

        self::assertSame('paid', $this->statutEnBase($order));
    }
}
