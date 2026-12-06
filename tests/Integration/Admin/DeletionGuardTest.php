<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Admin\DeletionGuard;
use App\Entity\ShippingZone;
use App\Entity\ShippingZoneCountry;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\MenuFactory;
use App\Factory\MenuItemFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\IntegrationTestCase;

final class DeletionGuardTest extends IntegrationTestCase
{
    private function garde(): DeletionGuard
    {
        return self::getContainer()->get(DeletionGuard::class);
    }

    public function testFamilleAvecInstrument(): void
    {
        $famille = InstrumentFamilyFactory::createOne();
        InstrumentFactory::createOne(['family' => $famille]);

        self::assertCount(1, $this->garde()->blockersFor($famille));
    }

    public function testFamilleAvecMenuEtEntree(): void
    {
        $famille = InstrumentFamilyFactory::createOne();
        MenuFactory::createOne(['family' => $famille]);
        MenuItemFactory::createOne(['url' => null, 'targetFamily' => $famille]);

        self::assertCount(2, $this->garde()->blockersFor($famille));
    }

    public function testFamilleSansLien(): void
    {
        self::assertSame([], $this->garde()->blockersFor(InstrumentFamilyFactory::createOne()));
    }

    public function testInstrumentCibleDUneEntreeDeMenu(): void
    {
        $instrument = InstrumentFactory::createOne();
        MenuItemFactory::createOne(['url' => null, 'targetInstrument' => $instrument]);

        self::assertCount(1, $this->garde()->blockersFor($instrument));
    }

    public function testInstrumentSansLien(): void
    {
        self::assertSame([], $this->garde()->blockersFor(InstrumentFactory::createOne()));
    }

    public function testProduitCommande(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->passerCommande(null, \App\Enum\OrderStatus::PendingPayment, $produit);

        self::assertCount(1, $this->garde()->blockersFor($produit));
    }

    public function testProduitSansCommande(): void
    {
        self::assertSame([], $this->garde()->blockersFor(ProductFactory::createOne()));
    }

    public function testZoneAvecPays(): void
    {
        $zone = (new ShippingZone())->setName('Zone gardée');
        $zone->addCountry((new ShippingZoneCountry())->setCountryCode('LU'));
        $this->em()->persist($zone);
        $this->em()->flush();

        self::assertCount(1, $this->garde()->blockersFor($zone));
        self::assertSame([], $this->garde()->blockersFor((new ShippingZone())->setName('Vide')));
    }

    public function testAutreEntiteNEstPasBloquee(): void
    {
        self::assertSame([], $this->garde()->blockersFor(UserFactory::createOne()));
    }
}
