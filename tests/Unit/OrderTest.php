<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\Shipping\Carrier;
use App\Tests\Support\Construction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private function commandeDeuxTaux(): \App\Entity\Order
    {
        $order = Construction::order();
        OrderItem::fromProduct($order, Construction::product('violon', 1999, 2100), 3);
        OrderItem::fromProduct($order, Construction::product('archet', 1000, 600), 1);

        return $order;
    }

    public function testAddItemRecalculeLesTotauxEnSommantLesLignes(): void
    {
        $order = $this->commandeDeuxTaux();

        // Lignes : 5997 HT + 1259 TVA ; 1000 HT + 60 TVA.
        self::assertSame(6997, $order->getTotalExclVatInCents());
        self::assertSame(1319, $order->getTotalVatInCents());
        self::assertSame(8316, $order->getTotalInclVatInCents());
        self::assertNull($order->getShippingExclVatInCents(), 'Port non appliqué.');
    }

    public function testApplyShippingVentileLePortEtMetAJourLesTotaux(): void
    {
        $order = $this->commandeDeuxTaux();

        $order->applyShipping(500);

        // Port 500 : 429 à 21 % (TVA 90) + 71 à 6 % (TVA 4).
        self::assertSame(500, $order->getShippingExclVatInCents());
        self::assertSame(94, $order->getShippingVatInCents());
        self::assertCount(2, $order->getShippingVatShares(), 'Une part par taux.');
        $parts = [];
        foreach ($order->getShippingVatShares() as $share) {
            $parts[$share->getVatRateBasisPoints()] = [$share->getShippingExclVatInCents(), $share->getVatInCents()];
        }
        self::assertSame([2100 => [429, 90], 600 => [71, 4]], $parts);
        self::assertSame(7497, $order->getTotalExclVatInCents(), 'Total HT = lignes + port.');
        self::assertSame(1413, $order->getTotalVatInCents(), 'Total TVA = lignes + port.');
        self::assertSame(8910, $order->getTotalInclVatInCents());
        self::assertSame($order->getTotalExclVatInCents() + $order->getTotalVatInCents(), $order->getTotalInclVatInCents(), 'Cohérence avec le CHECK SQL.');
    }

    public function testPortNulNeCreeAucunePart(): void
    {
        $order = $this->commandeDeuxTaux();

        $order->applyShipping(0);

        self::assertSame(0, $order->getShippingExclVatInCents());
        self::assertSame(0, $order->getShippingVatInCents());
        self::assertCount(0, $order->getShippingVatShares());
        self::assertSame(8316, $order->getTotalInclVatInCents());
    }

    public function testAddItemApresApplyShippingLeveUneLogicException(): void
    {
        $order = $this->commandeDeuxTaux();
        $order->applyShipping(500);

        $this->expectException(\LogicException::class);
        OrderItem::fromProduct($order, Construction::product('corde', 300), 1);
    }

    public function testApplyShippingDeuxFoisLeveUneLogicException(): void
    {
        $order = $this->commandeDeuxTaux();
        $order->applyShipping(500);

        $this->expectException(\LogicException::class);
        $order->applyShipping(500);
    }

    public function testApplyShippingSansLigneLeveUneLogicException(): void
    {
        $this->expectException(\LogicException::class);
        Construction::order()->applyShipping(500);
    }

    public function testApplyShippingNegatifLeveUneInvalidArgumentException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->commandeDeuxTaux()->applyShipping(-1);
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsHorsPanier(): iterable
    {
        foreach (OrderStatus::cases() as $status) {
            if (OrderStatus::Cart !== $status) {
                yield $status->value => [$status];
            }
        }
    }

    #[DataProvider('statutsHorsPanier')]
    public function testAddItemRefuseHorsStatutCart(OrderStatus $status): void
    {
        $order = Construction::order();
        Construction::placerDansLEtat($order, $status);

        $this->expectException(\LogicException::class);
        $order->addItem(new OrderItem($order, null, 'Violon', null, 1000, 2100, 1));
    }

    #[DataProvider('statutsHorsPanier')]
    public function testApplyShippingRefuseHorsStatutCart(OrderStatus $status): void
    {
        $order = $this->commandeDeuxTaux();
        Construction::placerDansLEtat($order, $status);

        $this->expectException(\LogicException::class);
        $order->applyShipping(500);
    }

    public function testAjouterDeuxFoisLaMemeLigneNeLaDuppliquePas(): void
    {
        $order = Construction::order();
        $item = OrderItem::fromProduct($order, Construction::product(), 1);

        $order->addItem($item);

        self::assertCount(1, $order->getItems(), 'Pas de doublon de ligne.');
        self::assertSame(1999 + 420, $order->getTotalInclVatInCents(), 'Totaux non doublés.');
    }

    public function testIsReadyForCheckoutExigeLignesEtPort(): void
    {
        $order = Construction::order();
        self::assertFalse($order->isReadyForCheckout(), 'Panier vide : pas prêt.');

        OrderItem::fromProduct($order, Construction::product(), 1);
        self::assertFalse($order->isReadyForCheckout(), 'Port non appliqué : pas prêt.');

        $order->applyShipping(0);
        self::assertTrue($order->isReadyForCheckout(), 'Lignes et port : prêt.');
    }

    public function testAssignReferenceUneSeuleFois(): void
    {
        $order = Construction::order();
        $order->assignReference('CMD-2026-000001');

        self::assertSame('CMD-2026-000001', $order->getReference());
        $this->expectException(\LogicException::class);
        $order->assignReference('CMD-2026-000002');
    }

    public function testAnonymizeAddressesConserveLePaysEtEstIdempotente(): void
    {
        $order = Construction::order(null, 'FR');
        $at = new \DateTimeImmutable('2036-01-01');

        $order->anonymizeAddresses($at);
        $shipping = $order->getShippingAddress();

        self::assertSame('FR', $shipping->getCountryCode(), 'Le pays de livraison est conservé.');
        self::assertSame('FR', $order->getBillingAddress()->getCountryCode(), 'Le pays de facturation est conservé.');
        self::assertSame('Anonyme', $shipping->getFirstName());
        self::assertSame('', $shipping->getLine1());
        self::assertNull($shipping->getPhone());
        self::assertSame($at, $order->getAddressesAnonymizedAt());

        $order->anonymizeAddresses(new \DateTimeImmutable('2040-06-01'));
        self::assertSame($at, $order->getAddressesAnonymizedAt(), 'Un second appel ne change pas la date.');
        self::assertSame($shipping, $order->getShippingAddress(), 'Un second appel ne remplace pas le snapshot.');
    }

    public function testRecordShipmentEnregistreLExpeditionSurUneCommandePayee(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::Paid);
        $at = new \DateTimeImmutable('2026-12-06 10:00');

        $order->recordShipment(Carrier::Colissimo, '6A123456', $at);

        self::assertSame(Carrier::Colissimo, $order->getCarrier());
        self::assertSame('6A123456', $order->getTrackingNumber());
        self::assertSame($at, $order->getShippedAt());
    }

    #[DataProvider('statutsNonPayes')]
    public function testRecordShipmentRefuseeHorsStatutPaid(OrderStatus $statut): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), $statut);

        $this->expectException(\LogicException::class);
        $order->recordShipment(Carrier::Dhl, 'ABC123', new \DateTimeImmutable());
    }

    /**
     * @return iterable<string, array{OrderStatus}>
     */
    public static function statutsNonPayes(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            if (OrderStatus::Paid !== $statut) {
                yield $statut->value => [$statut];
            }
        }
    }

    public function testRecordShipmentRefuseeDeuxFois(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::Paid);
        $order->recordShipment(Carrier::Dhl, 'ABC123', new \DateTimeImmutable());

        $this->expectException(\LogicException::class);
        $order->recordShipment(Carrier::Ups, 'XYZ789', new \DateTimeImmutable());
    }

    public function testRecordShipmentRefuseUnNumeroVideOuTropLong(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::Paid);

        try {
            $order->recordShipment(Carrier::Dhl, '', new \DateTimeImmutable());
            self::fail('Un numéro vide doit être refusé.');
        } catch (\InvalidArgumentException) {
        }
        $this->expectException(\InvalidArgumentException::class);
        $order->recordShipment(Carrier::Dhl, str_repeat('A', 65), new \DateTimeImmutable());
    }

    public function testAnonymizeAddressesEffaceLeNumeroDeSuiviEtGardeTransporteurEtDate(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::Paid);
        $shippedAt = new \DateTimeImmutable('2026-12-06 10:00');
        $order->recordShipment(Carrier::Bpost, 'ABC123', $shippedAt);

        $order->anonymizeAddresses(new \DateTimeImmutable('2036-01-01'));

        self::assertNull($order->getTrackingNumber());
        self::assertSame(Carrier::Bpost, $order->getCarrier());
        self::assertSame($shippedAt, $order->getShippedAt());
    }
}
