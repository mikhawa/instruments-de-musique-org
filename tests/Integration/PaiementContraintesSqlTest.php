<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\OrderStatus;
use App\Tests\Support\IntegrationTestCase;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * Contraintes SQL du paiement (migration, base construite par les migrations) : une écriture directe
 * qui contourne le workflow échoue.
 */
final class PaiementContraintesSqlTest extends IntegrationTestCase
{
    /**
     * @param array<string, mixed> $modifications
     */
    private function modifier(string $idBinaire, array $modifications): void
    {
        $this->connection()->update('orders', $modifications, ['id' => $idBinaire]);
    }

    public function testStatutPayeSansTracesDePaiementEstRejete(): void
    {
        $order = $this->passerCommande();

        try {
            $this->modifier($order->getId()->toBinary(), ['status' => 'paid']);
            self::fail('Un statut « paid » sans trace de paiement aurait dû être rejeté.');
        } catch (DriverException $e) {
            self::assertMatchesRegularExpression('/chk_orders_(paid_status|payment_complete)/', $e->getMessage());
        }
    }

    public function testStatutPayeSansPaidAtMaisAvecPasserelleEtReferenceEstRejeteParLeCheckDeStatut(): void
    {
        $order = $this->passerCommande();

        try {
            $this->modifier($order->getId()->toBinary(), ['status' => 'paid', 'payment_gateway' => 'fake', 'payment_reference' => 'FAKE-1']);
            self::fail('Le CHECK aurait dû rejeter la modification.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_orders_', $e->getMessage());
        }
    }

    public function testTracesPartiellesSontRejeteesParLeCheckDeCompletude(): void
    {
        $order = $this->passerCommande();

        try {
            $this->modifier($order->getId()->toBinary(), ['payment_gateway' => 'fake']);
            self::fail('Une passerelle sans référence ni date aurait dû être rejetée.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_orders_payment_complete', $e->getMessage());
        }
    }

    public function testPaidAtSurUneCommandeEnAttenteEstRejete(): void
    {
        $order = $this->passerCommande();

        try {
            $this->modifier($order->getId()->toBinary(), ['payment_gateway' => 'fake', 'payment_reference' => 'FAKE-2', 'paid_at' => '2026-12-05 10:00:00']);
            self::fail('Un paiement enregistré sur une commande « pending_payment » aurait dû être rejeté.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_orders_paid_status', $e->getMessage());
        }
    }

    public function testCommandePayeeParLeWorkflowRespecteLesContraintes(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);

        $ligne = $this->connection()->fetchAssociative('SELECT status, payment_gateway, payment_reference, paid_at FROM orders WHERE id = :id', ['id' => $order->getId()->toBinary()]);

        self::assertIsArray($ligne);
        self::assertSame('paid', $ligne['status']);
        self::assertSame('fake', $ligne['payment_gateway']);
        self::assertNotNull($ligne['payment_reference']);
        self::assertNotNull($ligne['paid_at']);
    }

    public function testUneCommandeAnnuleeNePeutPasPorterDePaidAt(): void
    {
        $order = $this->passerCommande(null, OrderStatus::Cancelled);

        try {
            $this->modifier($order->getId()->toBinary(), ['payment_gateway' => 'fake', 'payment_reference' => 'FAKE-3', 'paid_at' => '2026-12-05 10:00:00']);
            self::fail('Le CHECK chk_orders_paid_status aurait dû rejeter la modification.');
        } catch (DriverException $e) {
            self::assertStringContainsString('chk_orders_paid_status', $e->getMessage());
        }
    }

    public function testUneMemeTransactionNePeutPayerDeuxCommandes(): void
    {
        $premiere = $this->passerCommande(null, OrderStatus::Paid);
        $seconde = $this->passerCommande();
        $reference = (string) $premiere->getPaymentReference();

        try {
            $this->modifier($seconde->getId()->toBinary(), [
                'status' => 'paid', 'payment_gateway' => 'fake', 'payment_reference' => $reference, 'paid_at' => '2026-12-05 10:00:00',
            ]);
            self::fail('L\'index unique uniq_orders_payment aurait dû rejeter la référence en double.');
        } catch (UniqueConstraintViolationException $e) {
            self::assertStringContainsString('uniq_orders_payment', $e->getMessage());
        }
    }

    public function testPlusieursCommandesSansPaiementCoexistent(): void
    {
        $this->passerCommande();
        $this->passerCommande();

        self::assertSame(2, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM orders WHERE payment_reference IS NULL'), 'NULL ne viole pas l\'unicité.');
    }
}
