<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Cart\CartLine;
use App\Entity\OrderItem;
use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Entity\ShippingZoneCountry;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Order\Exception\EmptyCartException;
use App\Order\OrderBuilder;
use App\Shipping\UndeliverableCountryException;
use App\Tests\Support\IntegrationTestCase;

/**
 * OrderBuilder avec le vrai calculateur de port (zones et tranches en base) : la commande reste en mémoire.
 */
final class OrderBuilderTest extends IntegrationTestCase
{
    private function builder(): OrderBuilder
    {
        return self::getContainer()->get(OrderBuilder::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Belgique : 990 de port, offert à partir de 10000 HT.
        $zone = (new ShippingZone())->setName('Belgique');
        $zone->addCountry((new ShippingZoneCountry())->setCountryCode('BE'));
        $zone->addRate((new ShippingRate())->setMinItemsTotalExclVatInCents(0)->setPriceExclVatInCents(990));
        $zone->addRate((new ShippingRate())->setMinItemsTotalExclVatInCents(10000)->setPriceExclVatInCents(0));
        $this->em()->persist($zone);
        $this->em()->flush();
    }

    public function testLesLignesSontRecopieesDepuisLesProduits(): void
    {
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);
        $violon = ProductFactory::createOne(['name' => 'Violon', 'priceExclVatInCents' => 1999, 'vatRateBasisPoints' => 2100, 'imageFilename' => 'violon.png']);

        $order = $this->builder()->build($user, $adresse, $adresse, [new CartLine($violon, 3)]);

        self::assertCount(1, $order->getItems());
        $ligne = $order->getItems()->first();
        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertSame('Violon', $ligne->getProductName());
        self::assertSame('violon.png', $ligne->getProductImage());
        self::assertSame(1999, $ligne->getUnitPriceExclVatInCents());
        self::assertSame(2100, $ligne->getVatRateBasisPoints());
        self::assertSame(3, $ligne->getQuantity());
        self::assertSame(5997, $ligne->getLineTotalExclVatInCents(), '3 x 1999 = 5997 centimes HT.');
    }

    public function testLePortEstCalculeSurLeHtDesLignes(): void
    {
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);
        $petit = ProductFactory::createOne(['priceExclVatInCents' => 9999]);
        $grand = ProductFactory::createOne(['priceExclVatInCents' => 5000]);

        $sousSeuil = $this->builder()->build($user, $adresse, $adresse, [new CartLine($petit, 1)]);
        $auSeuil = $this->builder()->build($user, $adresse, $adresse, [new CartLine($grand, 2)]);

        self::assertSame(990, $sousSeuil->getShippingExclVatInCents(), '9999 HT : sous le seuil, port plein.');
        self::assertSame(0, $auSeuil->getShippingExclVatInCents(), '10000 HT : seuil atteint, port offert.');
    }

    public function testLeTotalTtcEstLaSommeDesLignesPlusLePortTtc(): void
    {
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);
        $a = ProductFactory::createOne(['priceExclVatInCents' => 1999, 'vatRateBasisPoints' => 2100]);
        $b = ProductFactory::createOne(['priceExclVatInCents' => 1000, 'vatRateBasisPoints' => 600]);
        $lignes = [new CartLine($a, 2), new CartLine($b, 1)];

        $order = $this->builder()->build($user, $adresse, $adresse, $lignes);

        $ttcLignes = array_sum(array_map(static fn (CartLine $l): int => $l->lineTotalInclVatInCents, $lignes));
        $portHt = (int) $order->getShippingExclVatInCents();
        $portTtc = $portHt + (int) $order->getShippingVatInCents();
        self::assertSame(990, $portHt);
        self::assertSame($ttcLignes + $portTtc, $order->getTotalInclVatInCents(), 'TTC = somme des lignes TTC + port TTC, en centimes entiers.');
        self::assertSame($order->getTotalExclVatInCents() + $order->getTotalVatInCents(), $order->getTotalInclVatInCents());
    }

    public function testLesSnapshotsDAdresseSontEgauxAuxAdresses(): void
    {
        $user = UserFactory::createOne();
        $livraison = AddressFactory::createOne(['user' => $user, 'firstName' => 'Anne', 'line1' => '1 rue A', 'city' => 'Gand', 'postalCode' => '9000']);
        $facturation = AddressFactory::createOne(['user' => $user, 'firstName' => 'Bruno', 'line1' => '2 rue B', 'city' => 'Liège', 'postalCode' => '4000']);

        $order = $this->builder()->build($user, $livraison, $facturation, [new CartLine(ProductFactory::createOne(), 1)]);

        self::assertSame('Anne', $order->getShippingAddress()->getFirstName());
        self::assertSame('1 rue A', $order->getShippingAddress()->getLine1());
        self::assertSame('Gand', $order->getShippingAddress()->getCity());
        self::assertSame('Bruno', $order->getBillingAddress()->getFirstName(), 'La facturation distincte de la livraison est respectée.');
        self::assertSame('Liège', $order->getBillingAddress()->getCity());
        self::assertSame('BE', $order->getShippingAddress()->getCountryCode());
    }

    public function testLaCommandeEstToujoursAuStatutCartSansReference(): void
    {
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);

        $order = $this->builder()->build($user, $adresse, $adresse, [new CartLine(ProductFactory::createOne(), 1)]);

        self::assertSame(OrderStatus::Cart, $order->getStatus());
        self::assertNull($order->getReference(), 'Le numéro est attribué à l\'entrée dans pending_payment.');
        self::assertTrue($order->isReadyForCheckout());
    }

    public function testLignesVidesLeveEmptyCartException(): void
    {
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);

        $this->expectException(EmptyCartException::class);
        $this->builder()->build($user, $adresse, $adresse, []);
    }

    public function testPaysHorsZoneLeveUneException(): void
    {
        $user = UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user, 'countryCode' => 'JP']);

        $this->expectException(UndeliverableCountryException::class);
        $this->builder()->build($user, $adresse, $adresse, [new CartLine(ProductFactory::createOne(), 1)]);
    }
}
