<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Entity\ShippingZoneCountry;
use App\Shipping\ShippingCostCalculator;
use App\Shipping\UndeliverableCountryException;
use App\Tests\Support\IntegrationTestCase;

final class ShippingCostCalculatorTest extends IntegrationTestCase
{
    private function calculateur(): ShippingCostCalculator
    {
        $em = $this->em();

        return new ShippingCostCalculator($em->getRepository(ShippingZoneCountry::class), $em->getRepository(ShippingRate::class));
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $zone = (new ShippingZone())->setName('Belgique');
        $zone->addCountry((new ShippingZoneCountry())->setCountryCode('BE'));
        $zone->addRate((new ShippingRate())->setMinItemsTotalExclVatInCents(0)->setPriceExclVatInCents(995));
        $zone->addRate((new ShippingRate())->setMinItemsTotalExclVatInCents(5000)->setPriceExclVatInCents(495));
        $zone->addRate((new ShippingRate())->setMinItemsTotalExclVatInCents(15000)->setPriceExclVatInCents(0));
        $this->em()->persist($zone);
        $this->em()->flush();
    }

    public function testTarifAuSeuilZero(): void
    {
        self::assertSame(995, $this->calculateur()->priceExclVatFor('BE', 100), 'Petit panier : tarif de base.');
        self::assertSame(995, $this->calculateur()->priceExclVatFor('BE', 4999), 'Juste sous le seuil : tarif de base.');
    }

    public function testTarifAuPlusGrandSeuilAtteint(): void
    {
        self::assertSame(495, $this->calculateur()->priceExclVatFor('BE', 5000), 'Le seuil exact est inclus.');
        self::assertSame(495, $this->calculateur()->priceExclVatFor('BE', 14999));
        self::assertSame(0, $this->calculateur()->priceExclVatFor('BE', 15000), 'Port offert au seuil.');
        self::assertSame(0, $this->calculateur()->priceExclVatFor('BE', 900000));
    }

    public function testCodePaysEnMinusculesAccepte(): void
    {
        self::assertSame(995, $this->calculateur()->priceExclVatFor('be', 100), 'Le code pays est normalisé.');
    }

    public function testPaysHorsZoneLeveUneException(): void
    {
        $this->expectException(UndeliverableCountryException::class);
        $this->calculateur()->priceExclVatFor('JP', 10000);
    }
}
