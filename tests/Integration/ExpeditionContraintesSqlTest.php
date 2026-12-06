<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\OrderStatus;
use App\Tests\Support\IntegrationTestCase;
use Doctrine\DBAL\Exception\DriverException;

/**
 * Contraintes SQL de l'expédition (migration, base construite par les migrations) : une écriture
 * directe qui contourne le workflow échoue.
 */
final class ExpeditionContraintesSqlTest extends IntegrationTestCase
{
    private const DATE = '2026-12-06 10:00:00';

    /**
     * @param array<string, mixed> $modifications
     */
    private function modifier(array $modifications): void
    {
        $order = $this->passerCommande(null, OrderStatus::Paid);
        $this->connection()->update('orders', $modifications, ['id' => $order->getId()->toBinary()]);
    }

    /**
     * @param array<string, mixed> $modifications
     */
    private function attendreViolation(array $modifications, string $contrainte): void
    {
        try {
            $this->modifier($modifications);
            self::fail(sprintf('La contrainte %s aurait dû rejeter la modification.', $contrainte));
        } catch (DriverException $e) {
            self::assertStringContainsString($contrainte, $e->getMessage());
        }
    }

    public function testStatutExpedieSansDateEstRejete(): void
    {
        $this->attendreViolation(['status' => 'shipped'], 'chk_orders_shipped_status');
    }

    public function testDateExpeditionSurCommandePayeeEstRejetee(): void
    {
        $this->attendreViolation(
            ['shipped_at' => self::DATE, 'carrier' => 'other', 'tracking_number' => 'SUIVI-1'],
            'chk_orders_shipped_status',
        );
    }

    public function testTransporteurSansDateExpeditionEstRejete(): void
    {
        $this->attendreViolation(['carrier' => 'other'], 'chk_orders_carrier_shipped');
    }

    public function testExpeditionSansNumeroNiAnonymisationEstRejetee(): void
    {
        $this->attendreViolation(
            ['status' => 'shipped', 'shipped_at' => self::DATE, 'carrier' => 'other'],
            'chk_orders_tracking',
        );
    }

    public function testExpeditionSansNumeroAvecAdressesAnonymiseesEstAcceptee(): void
    {
        $this->modifier(['status' => 'shipped', 'shipped_at' => self::DATE, 'carrier' => 'other', 'addresses_anonymized_at' => self::DATE]);

        $this->addToAssertionCount(1);
    }

    public function testCommandeRembourseeSansDateExpeditionEstAcceptee(): void
    {
        $this->modifier(['status' => 'refunded']);

        $this->addToAssertionCount(1);
    }
}
