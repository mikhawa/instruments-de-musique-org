<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Enum\OrderStatus;
use App\Tests\Support\Construction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderRecordPaymentTest extends TestCase
{
    public function testUneCommandeNeuveNePorteAucuneTraceDePaiement(): void
    {
        $order = Construction::order();

        self::assertNull($order->getPaymentGateway());
        self::assertNull($order->getPaymentReference());
        self::assertNull($order->getPaidAt());
    }

    public function testRecordPaymentEnregistreLesTroisTracesSansChangerLeStatut(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::PendingPayment);
        $date = new \DateTimeImmutable('2026-12-05 10:00:00');

        $order->recordPayment('fake', 'FAKE-ABC', $date);

        self::assertSame('fake', $order->getPaymentGateway());
        self::assertSame('FAKE-ABC', $order->getPaymentReference());
        self::assertSame($date, $order->getPaidAt());
        self::assertSame(OrderStatus::PendingPayment, $order->getStatus(), 'Seul le workflow change le statut.');
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsInterdits(): iterable
    {
        foreach ([OrderStatus::Cart, OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled, OrderStatus::Refunded] as $statut) {
            yield $statut->value => [$statut];
        }
    }

    #[DataProvider('statutsInterdits')]
    public function testRecordPaymentRefuseUnStatutAutreQueEnAttenteDePaiement(OrderStatus $statut): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), $statut);

        $this->expectException(\LogicException::class);
        $order->recordPayment('fake', 'FAKE-1', new \DateTimeImmutable());
    }

    public function testRecordPaymentRefuseUnDoubleEnregistrement(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::PendingPayment);
        $order->recordPayment('fake', 'FAKE-1', new \DateTimeImmutable());

        $this->expectException(\LogicException::class);
        $order->recordPayment('fake', 'FAKE-2', new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valeursInvalides(): iterable
    {
        yield 'passerelle vide' => ['', 'FAKE-1'];
        yield 'passerelle trop longue (21)' => [str_repeat('a', 21), 'FAKE-1'];
        yield 'référence vide' => ['fake', ''];
        yield 'référence trop longue (65)' => ['fake', str_repeat('r', 65)];
    }

    #[DataProvider('valeursInvalides')]
    public function testRecordPaymentRefuseDesValeursHorsLimites(string $passerelle, string $reference): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::PendingPayment);

        $this->expectException(\InvalidArgumentException::class);
        $order->recordPayment($passerelle, $reference, new \DateTimeImmutable());
    }

    public function testLesLimitesExactesSontAcceptees(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::PendingPayment);

        $order->recordPayment(str_repeat('a', 20), str_repeat('r', 64), new \DateTimeImmutable());

        self::assertSame(20, \strlen((string) $order->getPaymentGateway()));
        self::assertSame(64, \strlen((string) $order->getPaymentReference()));
    }
}
