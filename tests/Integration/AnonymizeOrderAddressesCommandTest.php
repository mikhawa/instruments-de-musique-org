<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Gdpr\OrderAddressPurger;
use App\Gdpr\RetentionPolicy;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\PaymentResult;
use App\Tests\Support\IntegrationTestCase;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Ulid;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;

/**
 * Commande de purge RGPD avec horloge simulée ; la date de création est posée par SQL.
 */
final class AnonymizeOrderAddressesCommandTest extends IntegrationTestCase
{
    use ClockSensitiveTrait;

    /**
     * Passe une commande puis antidate sa création (colonne created_at) ; l'horloge n'est pas encore simulée.
     */
    private function commandeCreeeLe(OrderStatus $etat, string $date): Uuid
    {
        $order = $this->passerCommande(null, $etat);
        $this->connection()->executeStatement(
            'UPDATE orders SET created_at = :date WHERE id = :id',
            ['date' => $date.' 12:00:00', 'id' => $order->getId()->toBinary()],
        );

        return $order->getId();
    }

    /**
     * @param array<string, mixed> $entree
     */
    private function lancer(array $entree = []): CommandTester
    {
        $this->em()->clear();
        $commande = (new Application(self::$kernel ?? self::fail('Le noyau doit être démarré.')))->find('app:rgpd:anonymiser-adresses-commandes');
        $testeur = new CommandTester($commande);
        $testeur->execute($entree);

        return $testeur;
    }

    private function relire(Uuid $id): Order
    {
        return $this->em()->find(Order::class, $id) ?? self::fail('Commande introuvable.');
    }

    private function assertAnonymisee(Uuid $id, string $message): void
    {
        self::assertNotNull($this->relire($id)->getAddressesAnonymizedAt(), $message);
    }

    private function assertIntacte(Uuid $id, OrderStatus $statut, string $message): void
    {
        $order = $this->relire($id);
        self::assertNull($order->getAddressesAnonymizedAt(), $message);
        self::assertSame($statut, $order->getStatus(), $message);
    }

    public function testDelaiLegalAnonymiseLesCommandesPayeesDe2026SeulementPasCellesDe2027(): void
    {
        $de2026 = $this->commandeCreeeLe(OrderStatus::Paid, '2026-06-15');
        $de2027 = $this->commandeCreeeLe(OrderStatus::Paid, '2027-02-01');
        self::mockTime('2037-01-15 10:00:00');

        $this->lancer();

        $this->assertAnonymisee($de2026, 'Une commande payée de 2026 est au-delà de 10 ans au 15/01/2037.');
        $this->assertIntacte($de2027, OrderStatus::Paid, 'Une commande de 2027 reste dans le délai légal.');
    }

    public function testDelaiCourtSurLesCommandesJamaisPayees(): void
    {
        $enAttenteAncienne = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2026-03-01');
        $annuleeAncienne = $this->commandeCreeeLe(OrderStatus::Cancelled, '2026-03-01');
        $enAttenteRecente = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2026-04-01');
        $annuleeRecente = $this->commandeCreeeLe(OrderStatus::Cancelled, '2026-04-01');
        $payee = $this->commandeCreeeLe(OrderStatus::Paid, '2026-03-01');
        $expediee = $this->commandeCreeeLe(OrderStatus::Shipped, '2026-03-01');
        $remboursee = $this->commandeCreeeLe(OrderStatus::Refunded, '2026-03-01');
        self::mockTime('2027-03-15 10:00:00');

        $this->lancer();

        $this->assertAnonymisee($enAttenteAncienne, 'Une commande en attente de plus de 12 mois est anonymisée.');
        self::assertSame(OrderStatus::Cancelled, $this->relire($enAttenteAncienne)->getStatus(), 'Elle est d\'abord annulée par le workflow.');
        $this->assertAnonymisee($annuleeAncienne, 'Une commande annulée de plus de 12 mois est anonymisée.');
        $this->assertIntacte($enAttenteRecente, OrderStatus::PendingPayment, 'Moins de 12 mois : intacte.');
        $this->assertIntacte($annuleeRecente, OrderStatus::Cancelled, 'Moins de 12 mois : intacte.');
        $this->assertIntacte($payee, OrderStatus::Paid, 'Une commande payée suit le délai légal, pas le délai court.');
        $this->assertIntacte($expediee, OrderStatus::Shipped, 'Une commande expédiée suit le délai légal.');
        $this->assertIntacte($remboursee, OrderStatus::Refunded, 'Une commande remboursée suit le délai légal.');
    }

    public function testLaPurgeDUneCommandeExpedieeEffaceLeNumeroDeSuivi(): void
    {
        $expediee = $this->commandeCreeeLe(OrderStatus::Shipped, '2016-03-01');
        self::assertNotNull($this->relire($expediee)->getTrackingNumber());
        self::mockTime('2027-03-15 10:00:00');

        $this->lancer();

        $order = $this->relire($expediee);
        self::assertNotNull($order->getAddressesAnonymizedAt());
        self::assertNull($order->getTrackingNumber(), 'Le numéro de suivi est purgé avec les adresses.');
        self::assertNotNull($order->getCarrier(), 'Le transporteur reste (CHECK « tout ou rien » sur la date d\'expédition).');
    }

    public function testCommandePurgeeNePeutPlusEtrePayee(): void
    {
        $id = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2026-03-01');
        self::mockTime('2027-03-15 10:00:00');
        $this->lancer();

        // Une commande non payée purgée est annulée : « pay » est de toute façon impossible, la garde couvre le cas.
        $order = $this->relire($id);
        $this->expectException(NotEnabledTransitionException::class);
        self::getContainer()->get(OrderWorkflow::class)->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-TEST-'.new Ulid(), $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);
    }

    public function testLaGardePayBloqueUneCommandeEnAttenteAuxAdressesAnonymisees(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment);
        $order->anonymizeAddresses(new \DateTimeImmutable());
        $this->em()->flush();

        $this->expectException(NotEnabledTransitionException::class);
        self::getContainer()->get(OrderWorkflow::class)->transition($order, OrderTransition::Pay, [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-TEST-'.new Ulid(), $order->getId(), $order->getTotalInclVatInCents(), 'EUR')]);
    }

    public function testCommandesDejaAnonymiseesNeSontPasRetouchees(): void
    {
        $id = $this->commandeCreeeLe(OrderStatus::Cancelled, '2026-03-01');
        $order = $this->relire($id);
        $dejaLe = new \DateTimeImmutable('2026-05-05 08:00:00');
        $order->anonymizeAddresses($dejaLe);
        $this->em()->flush();
        self::mockTime('2027-03-15 10:00:00');

        $this->lancer();

        self::assertEquals($dejaLe, $this->relire($id)->getAddressesAnonymizedAt(), 'La date d\'anonymisation initiale est conservée.');
    }

    public function testDryRunNEcritRienEtAfficheLesDeuxNombres(): void
    {
        $enAttente = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2026-03-01');
        $annulee = $this->commandeCreeeLe(OrderStatus::Cancelled, '2026-03-01');
        $payee = $this->commandeCreeeLe(OrderStatus::Paid, '2026-03-01');
        self::mockTime('2037-01-15 10:00:00');

        $testeur = $this->lancer(['--dry-run' => true]);

        self::assertSame(0, $testeur->getStatusCode());
        self::assertStringContainsString('2 commande(s) jamais payée(s) et 3 commande(s) au total', $testeur->getDisplay());
        $this->assertIntacte($enAttente, OrderStatus::PendingPayment, 'Rien n\'est écrit en simulation.');
        $this->assertIntacte($annulee, OrderStatus::Cancelled, 'Rien n\'est écrit en simulation.');
        $this->assertIntacte($payee, OrderStatus::Paid, 'Rien n\'est écrit en simulation.');
    }

    public function testBatchSizeTraiteToutesLesCommandes(): void
    {
        $nonPayees = [];
        $payees = [];
        for ($i = 0; $i < 5; ++$i) {
            $nonPayees[] = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2026-03-01');
            $payees[] = $this->commandeCreeeLe(OrderStatus::Paid, '2026-03-01');
        }
        self::mockTime('2037-01-15 10:00:00');

        $testeur = $this->lancer(['--batch-size' => '2']);

        self::assertSame(0, $testeur->getStatusCode());
        foreach ($nonPayees as $id) {
            $this->assertAnonymisee($id, 'Chaque commande jamais payée doit être traitée malgré les lots de 2.');
        }
        foreach ($payees as $id) {
            $this->assertAnonymisee($id, 'Chaque commande payée au-delà du délai légal doit être traitée malgré les lots de 2.');
        }
        self::assertStringContainsString('5 commande(s) jamais payée(s) et 5 autre(s) commande(s)', $testeur->getDisplay());
    }

    public function testBatchSizeInvalideEstRefuse(): void
    {
        $testeur = $this->lancer(['--batch-size' => '0']);

        self::assertSame(2, $testeur->getStatusCode(), 'Command::INVALID attendu.');
    }

    public function testLesDelaisParametresSontRespectesParLeService(): void
    {
        $enAttenteRecente = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2027-01-20');
        $enAttenteTresRecente = $this->commandeCreeeLe(OrderStatus::PendingPayment, '2027-03-01');
        $payeeAncienne = $this->commandeCreeeLe(OrderStatus::Paid, '2025-12-01');
        $payeeRecente = $this->commandeCreeeLe(OrderStatus::Paid, '2026-06-01');
        self::mockTime('2027-03-15 10:00:00');
        $maintenant = self::getContainer()->get(ClockInterface::class)->now();
        $this->em()->clear();

        $purgeur = self::getContainer()->get(OrderAddressPurger::class);
        $purgeur->purgeUnpaid(RetentionPolicy::unpaidOrdersCutoff($maintenant, 1));
        $purgeur->purgeAll(RetentionPolicy::paidOrdersCutoff($maintenant, 1));

        $this->em()->clear();
        $this->assertAnonymisee($enAttenteRecente, 'Avec 1 mois, une commande de 8 semaines est purgée.');
        $this->assertIntacte($enAttenteTresRecente, OrderStatus::PendingPayment, 'Avec 1 mois, une commande de 2 semaines est conservée.');
        $this->assertAnonymisee($payeeAncienne, 'Avec 1 an, une commande payée de 2025 est purgée au 15/03/2027.');
        $this->assertIntacte($payeeRecente, OrderStatus::Paid, 'Avec 1 an, une commande payée de juin 2026 est conservée.');
    }
}
