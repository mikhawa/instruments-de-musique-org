<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Cart\CartLine;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Order\OrderBuilder;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\Fake\FakePaymentScenario;
use App\Payment\PaymentHandling;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Payment\PaymentResultHandler;
use App\Tests\Support\IntegrationTestCase;
use App\Tests\Support\LitLesEmailsEnFile;
use Symfony\Component\Uid\Uuid;

/**
 * Point d'entrée unique du résultat d'un paiement (ADR 0004 §2) : issues, stock, email, annulation d'office.
 */
final class PaymentResultHandlerTest extends IntegrationTestCase
{
    use LitLesEmailsEnFile;

    private function handler(): PaymentResultHandler
    {
        return self::getContainer()->get(PaymentResultHandler::class);
    }

    private function passerelle(): FakePaymentGateway
    {
        return self::getContainer()->get(FakePaymentGateway::class);
    }

    private function simuler(Order $order, FakePaymentScenario $scenario): PaymentHandling
    {
        return $this->handler()->handle($this->passerelle()->simulate($order, $scenario));
    }

    private function stockEnBase(Product $produit): int
    {
        return (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]);
    }

    private function statutEnBase(Order $order): string
    {
        return (string) $this->connection()->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ligneCommande(Order $order): array
    {
        return $this->connection()->fetchAssociative('SELECT status, payment_gateway, payment_reference, paid_at FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]) ?: self::fail('Commande introuvable.');
    }

    public function testSuccesPayeLaCommandeEnregistreLePaiementDecrementeLeStockEtMetUnEmailEnFile(): void
    {
        $produit = ProductFactory::createOne(['priceExclVatInCents' => 1999, 'stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::Paid, $traitement->outcome);
        $ligne = $this->ligneCommande($order);
        self::assertSame('paid', $ligne['status']);
        self::assertSame('fake', $ligne['payment_gateway']);
        self::assertStringStartsWith('FAKE-', (string) $ligne['payment_reference']);
        self::assertNotNull($ligne['paid_at'], 'La date de paiement est enregistrée.');
        self::assertSame(7, $this->stockEnBase($produit), 'Stock 10 - 3 = 7, relu en SQL.');
        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Un seul email de confirmation en file.');
    }

    public function testLEmailEnFileVisseLeClientEtLaCommande(): void
    {
        $user = UserFactory::createOne(['email' => 'acheteur@exemple.test']);
        $order = $this->passerCommande($user);

        $this->simuler($order, FakePaymentScenario::Success);

        $emails = $this->emailsEnFile();
        self::assertCount(1, $emails);
        self::assertSame('acheteur@exemple.test', $emails[0]->getTo()[0]->getAddress());
        self::assertStringContainsString((string) $order->getReference(), (string) $emails[0]->getSubject());
    }

    public function testDoubleClicLeSecondPaiementEstAlreadyPaidSansSecondEmailNiSecondDebitDeStock(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);
        $this->simuler($order, FakePaymentScenario::Success);
        $referenceInitiale = $this->ligneCommande($order)['payment_reference'];

        $second = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::AlreadyPaid, $second->outcome);
        self::assertSame(8, $this->stockEnBase($produit), 'Le stock n\'est débité qu\'une fois.');
        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Aucun second email.');
        self::assertSame($referenceInitiale, $this->ligneCommande($order)['payment_reference'], 'La première référence est conservée.');
    }

    public function testUnPaiementSurCommandeExpedieeOuRembourseeEstAlreadyPaid(): void
    {
        foreach ([OrderStatus::Shipped, OrderStatus::Refunded] as $statut) {
            $order = $this->passerCommande(null, $statut);
            $mails = $this->nombreDEmailsEnFile();

            $traitement = $this->simuler($order, FakePaymentScenario::Success);

            self::assertSame(PaymentOutcome::AlreadyPaid, $traitement->outcome, sprintf('Statut %s.', $statut->value));
            self::assertSame($statut->value, $this->statutEnBase($order));
            self::assertSame($mails, $this->nombreDEmailsEnFile());
        }
    }

    public function testEchecLaisseLaCommandeEnAttenteSansToucherAuStockNiEnvoyerDEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);

        $traitement = $this->simuler($order, FakePaymentScenario::Declined);

        self::assertSame(PaymentOutcome::Declined, $traitement->outcome);
        $ligne = $this->ligneCommande($order);
        self::assertSame('pending_payment', $ligne['status']);
        self::assertNull($ligne['payment_reference'], 'Aucune trace de paiement.');
        self::assertSame(10, $this->stockEnBase($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testApresUnEchecUnNouvelEssaiPeutReussir(): void
    {
        $order = $this->passerCommande();
        $this->simuler($order, FakePaymentScenario::Declined);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::Paid, $traitement->outcome);
    }

    public function testEchecSurCommandePayeeEstAlreadyPaidEtSurAnnuleeNotPayable(): void
    {
        $payee = $this->passerCommande(null, OrderStatus::Paid);
        $annulee = $this->passerCommande(null, OrderStatus::Cancelled);

        self::assertSame(PaymentOutcome::AlreadyPaid, $this->simuler($payee, FakePaymentScenario::Declined)->outcome);
        self::assertSame(PaymentOutcome::NotPayable, $this->simuler($annulee, FakePaymentScenario::Declined)->outcome);
        self::assertSame('paid', $this->statutEnBase($payee), 'Un échec tardif ne défait pas un paiement.');
    }

    public function testAbandonAnnuleLaCommandeSansToucherAuStockNiEnvoyerDEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);

        $traitement = $this->simuler($order, FakePaymentScenario::Abandon);

        self::assertSame(PaymentOutcome::Cancelled, $traitement->outcome);
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testAbandonRepeteEstAlreadyCancelledEtSurCommandePayeeNotCancellable(): void
    {
        $order = $this->passerCommande();
        $this->simuler($order, FakePaymentScenario::Abandon);
        $payee = $this->passerCommande(null, OrderStatus::Paid);

        self::assertSame(PaymentOutcome::AlreadyCancelled, $this->simuler($order, FakePaymentScenario::Abandon)->outcome);
        self::assertSame(PaymentOutcome::NotCancellable, $this->simuler($payee, FakePaymentScenario::Abandon)->outcome);
        self::assertSame('paid', $this->statutEnBase($payee), 'Une commande payée n\'est jamais annulée par un abandon.');
    }

    public function testCommandeInconnueRenvoieUnknownOrderSansException(): void
    {
        $traitement = $this->handler()->handle(PaymentResult::succeeded('fake', 'FAKE-X', Uuid::v7(), 100, 'EUR'));

        self::assertSame(PaymentOutcome::UnknownOrder, $traitement->outcome);
        self::assertNull($traitement->order);
    }

    public function testRuptureAnnuleLaCommandeDOfficeSansDebiterLeStockNiEnvoyerDEmail(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);
        // Un autre client a pris des exemplaires entre le checkout et le paiement.
        $this->connection()->executeStatement('UPDATE product SET stock = 1 WHERE slug = :s', ['s' => $produit->getSlug()]);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::OutOfStock, $traitement->outcome);
        $ligne = $this->ligneCommande($order);
        self::assertSame('cancelled', $ligne['status'], 'Annulation d\'office (décision de l\'humain).');
        self::assertNull($ligne['payment_reference'], 'Aucune trace de paiement.');
        self::assertNull($ligne['paid_at']);
        self::assertSame(1, $this->stockEnBase($produit), 'Stock intact.');
        self::assertSame(0, $this->nombreDEmailsEnFile(), 'Aucun email de confirmation.');
        self::assertCount(1, $traitement->shortages);
        self::assertSame(3, $traitement->shortages[0]->requested);
        self::assertSame(1, $traitement->shortages[0]->available);
        self::assertSame($produit->getSlug(), $traitement->shortages[0]->productSlug);
    }

    public function testRuptureConserveLaReferenceDeLaCommande(): void
    {
        $order = $this->passerCommande();
        $reference = $order->getReference();
        $this->connection()->executeStatement('UPDATE product SET stock = 0');

        $this->simuler($order, FakePaymentScenario::Success);

        self::assertNotNull($reference);
        self::assertSame($reference, $this->connection()->fetchOne('SELECT reference FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]));
    }

    public function testLEntityManagerResteOuvertApresUneRupture(): void
    {
        $order = $this->passerCommande();
        $this->connection()->executeStatement('UPDATE product SET stock = 0');

        $this->simuler($order, FakePaymentScenario::Success);

        self::assertTrue($this->em()->isOpen(), 'Aucune exception : l\'EntityManager doit rester ouvert.');
        self::assertSame(OrderStatus::Cancelled, $order->getStatus(), 'L\'entité en mémoire est cohérente avec la base.');
    }

    public function testUnSeulProduitEnRuptureSuffitEtLeStockDesAutresLignesResteIntact(): void
    {
        $abondant = ProductFactory::createOne(['stock' => 10]);
        $rare = ProductFactory::createOne(['stock' => 5]);
        $order = $this->passerCommandeDeuxLignes($abondant, 2, $rare, 3);
        $this->connection()->executeStatement('UPDATE product SET stock = 1 WHERE slug = :s', ['s' => $rare->getSlug()]);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::OutOfStock, $traitement->outcome);
        self::assertCount(1, $traitement->shortages, 'Seule la ligne en rupture est signalée.');
        self::assertSame($rare->getSlug(), $traitement->shortages[0]->productSlug);
        self::assertSame(10, $this->stockEnBase($abondant), 'Le stock de l\'autre ligne n\'est pas débité.');
        self::assertSame(1, $this->stockEnBase($rare));
    }

    public function testCommandeDeDeuxLignesPayeeDebiteChaqueProduit(): void
    {
        $a = ProductFactory::createOne(['stock' => 10]);
        $b = ProductFactory::createOne(['stock' => 4]);
        $order = $this->passerCommandeDeuxLignes($a, 2, $b, 4);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::Paid, $traitement->outcome);
        self::assertSame(8, $this->stockEnBase($a));
        self::assertSame(0, $this->stockEnBase($b));
    }

    private function passerCommandeDeuxLignes(Product $premier, int $quantitePremier, Product $second, int $quantiteSecond): Order
    {
        $container = self::getContainer();
        $this->assurerZoneDePort();
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);
        $order = $container->get(OrderBuilder::class)->build($user, $adresse, $adresse, [new CartLine($premier, $quantitePremier), new CartLine($second, $quantiteSecond)]);
        $this->em()->persist($order);
        $container->get(OrderWorkflow::class)->transition($order, OrderTransition::Checkout);

        return $order;
    }

    public function testProduitSupprimeCompteCommeUneRuptureEtLeNomFigeEstConserve(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon ancien', 'stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 1);
        $this->connection()->executeStatement('DELETE FROM product WHERE slug = :s', ['s' => $produit->getSlug()]);
        $this->em()->clear();
        $order = $this->em()->find(Order::class, $order->getId()) ?? self::fail('Commande introuvable.');

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::OutOfStock, $traitement->outcome);
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertCount(1, $traitement->shortages);
        self::assertNull($traitement->shortages[0]->productSlug, 'Ligne sans produit.');
        self::assertSame('Violon ancien', $traitement->shortages[0]->productName, 'Le nom vient du snapshot.');
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testProduitDepublieMaisEnStockLaVenteEstHonoree(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);
        $this->connection()->executeStatement('UPDATE product SET is_published = 0 WHERE slug = :s', ['s' => $produit->getSlug()]);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::Paid, $traitement->outcome);
        self::assertSame(8, $this->stockEnBase($produit));
    }

    public function testStockExactementEgalALaQuantiteEstAccepteEtMetLeStockAZero(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::Paid, $traitement->outcome);
        self::assertSame(0, $this->stockEnBase($produit));
    }

    public function testDeuxCommandesSurLeDernierExemplaireLaSecondeEstAnnuleeALaPlace(): void
    {
        $produit = ProductFactory::createOne(['stock' => 1]);
        $premiere = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 1);
        $seconde = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 1);

        $a = $this->simuler($premiere, FakePaymentScenario::Success);
        $b = $this->simuler($seconde, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::Paid, $a->outcome);
        self::assertSame(PaymentOutcome::OutOfStock, $b->outcome);
        self::assertSame('paid', $this->statutEnBase($premiere));
        self::assertSame('cancelled', $this->statutEnBase($seconde));
        self::assertSame(0, $this->stockEnBase($produit), 'Jamais de stock négatif.');
        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Un seul email, pour la commande payée.');
    }

    public function testCommandeAuxAdressesAnonymiseesEstNotPayableSansEffet(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 2);
        $order->anonymizeAddresses(new \DateTimeImmutable());
        $this->em()->flush();

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::NotPayable, $traitement->outcome, 'La garde guard.pay refuse les adresses anonymisées.');
        self::assertSame('pending_payment', $this->statutEnBase($order));
        self::assertSame(10, $this->stockEnBase($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testPaiementSurCommandeAnnuleeEstNotPayable(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Cancelled);

        $traitement = $this->simuler($order, FakePaymentScenario::Success);

        self::assertSame(PaymentOutcome::NotPayable, $traitement->outcome);
        self::assertSame('cancelled', $this->statutEnBase($order));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testStockEpuiseApresPlusieursPaiementsLaDerniereCommandeEstAnnulee(): void
    {
        $produit = ProductFactory::createOne(['stock' => 4]);
        foreach ([2, 2, 1] as $quantite) {
            $this->simuler($this->passerCommande(null, OrderStatus::PendingPayment, $produit, $quantite), FakePaymentScenario::Success);
        }

        self::assertSame(0, $this->stockEnBase($produit), '2 + 2 vendus, la troisième est annulée.');
        self::assertSame(2, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM orders WHERE status = 'paid'"));
        self::assertSame(1, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM orders WHERE status = 'cancelled'"));
    }

    public function testLeFiletDuSubscriberNAnnulePasLaCommande(): void
    {
        // Appel direct de transition(Pay) sans passer par le handler, sur un stock devenu insuffisant (ADR 0004 §2, « filet »).
        $produit = ProductFactory::createOne(['stock' => 5]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);
        $this->connection()->executeStatement('UPDATE product SET stock = 1 WHERE slug = :s', ['s' => $produit->getSlug()]);
        $workflow = self::getContainer()->get(OrderWorkflow::class);

        try {
            $workflow->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-FILET', $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);
            self::fail('Le filet doit lever InsufficientStockException.');
        } catch (\App\Inventory\InsufficientStockException) {
            // attendu : rollback complet
        }

        self::assertSame('pending_payment', $this->statutEnBase($order), 'Rollback : la commande reste en attente.');
        self::assertNull($this->ligneCommande($order)['payment_reference'], 'Pas de trace de paiement après rollback.');
        self::assertSame(1, $this->stockEnBase($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile(), 'Rollback : l\'email est annulé avec la transaction.');
    }

    public function testApresLeFiletLePaiementParLeHandlerConstateLaRuptureEtAnnule(): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);
        $this->connection()->executeStatement('UPDATE product SET stock = 0 WHERE slug = :s', ['s' => $produit->getSlug()]);
        try {
            self::getContainer()->get(OrderWorkflow::class)->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-FILET-2', $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);
            self::fail('Le filet doit lever InsufficientStockException.');
        } catch (\App\Inventory\InsufficientStockException) {
            // rollback : l'EntityManager est fermé, on repart d'un noyau neuf (comme une nouvelle requête).
        }
        self::assertFalse($this->em()->isOpen(), 'Doctrine ORM 3 ferme l\'EntityManager sur exception.');
        self::ensureKernelShutdown();
        self::bootKernel();

        $traitement = $this->handler()->handle(PaymentResult::succeeded('fake', 'FAKE-RETRY', $order->getId(), $order->getTotalInclVatInCents(), 'EUR'));

        self::assertSame(PaymentOutcome::OutOfStock, $traitement->outcome);
        self::assertSame('cancelled', (string) $this->connection()->fetchOne('SELECT status FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }
}
