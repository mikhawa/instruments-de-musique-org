<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\PaymentResult;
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
        $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-AUTRE', Uuid::v7())]);
    }

    public function testPayAvecUnPaiementRefuseOuAbandonneEstRefuse(): void
    {
        foreach ([PaymentResult::declined(...), PaymentResult::abandoned(...)] as $fabrique) {
            $order = $this->passerCommande();
            try {
                $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => $fabrique('fake', 'FAKE-KO-'.$order->getId()->toRfc4122(), $order->getId())]);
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

        $this->workflow()->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-DIRECT', $order->getId())]);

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
                    PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-SAUT', $order->getId()),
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
        $this->workflow()->transition($order, $transition, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-REFUS', $order->getId())]);
    }

    public function testExpedierUneCommandePayeeNeChangeNiLeStockNiLesEmails(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::Paid, $produit, 2);
        $emails = $this->nombreDEmailsEnFile();

        $this->workflow()->transition($order, OrderTransition::Ship);

        self::assertSame('shipped', $this->statutEnBase($order));
        self::assertSame(8, (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]));
        self::assertSame($emails, $this->nombreDEmailsEnFile());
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
}
