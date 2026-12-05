<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Tests\Support\Construction;
use App\Tests\Support\IntegrationTestCase;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class CommandePersistanceTest extends IntegrationTestCase
{
    public function testAllerRetourDeLaCommandeAvecSnapshotsEtPartsDePort(): void
    {
        $order = $this->persistOrder();
        $id = $order->getId();
        $livraison = $order->getShippingAddress();
        $facturation = $order->getBillingAddress();
        $totaux = [$order->getTotalExclVatInCents(), $order->getTotalVatInCents(), $order->getTotalInclVatInCents()];
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $id);

        self::assertNotNull($relue, 'La commande doit être retrouvée par son UUID (objet).');
        self::assertSame(OrderStatus::Cart, $relue->getStatus(), 'Le statut doit être relu comme OrderStatus.');
        self::assertEquals($livraison, $relue->getShippingAddress(), 'Snapshot de livraison relu à l\'identique.');
        self::assertEquals($facturation, $relue->getBillingAddress(), 'Snapshot de facturation relu à l\'identique.');
        self::assertSame('FR', $relue->getBillingAddress()->getCountryCode());
        self::assertSame($totaux, [$relue->getTotalExclVatInCents(), $relue->getTotalVatInCents(), $relue->getTotalInclVatInCents()], 'Totaux relus à l\'identique.');
        self::assertSame(500, $relue->getShippingExclVatInCents());
        self::assertCount(2, $relue->getItems(), 'Deux lignes relues.');
        self::assertCount(2, $relue->getShippingVatShares(), 'Deux parts de port relues.');
        self::assertSame(500, array_sum($relue->getShippingVatShares()->map(static fn ($s) => $s->getShippingExclVatInCents())->toArray()), 'Somme des parts relue = port.');
    }

    public function testFindParUuidSousFormeDeChaine(): void
    {
        $order = $this->persistOrder();
        $chaine = $order->getId()->toRfc4122();
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $chaine);

        self::assertNotNull($relue, 'La commande doit être retrouvée par son UUID (chaîne RFC 4122).');
        self::assertTrue($order->getId()->equals($relue->getId()));
    }

    public function testLeSnapshotDeLigneResteIdentiqueApresModificationDuProduitEnBase(): void
    {
        $order = $this->persistOrder();
        $item = $order->getItems()->first();
        self::assertNotFalse($item, 'La commande doit contenir une ligne.');
        $nom = $item->getProductName();
        $prix = $item->getUnitPriceExclVatInCents();
        $produit = $item->getProduct();
        self::assertNotNull($produit, 'La ligne doit référencer son produit.');
        $produit->setName('Renommé')->setPriceExclVatInCents(123456);
        $this->em()->flush();
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $order->getId());
        self::assertNotNull($relue, 'La commande doit être retrouvée.');
        $ligne = $relue->getItems()->first();
        self::assertNotFalse($ligne, 'La ligne doit être retrouvée.');

        self::assertSame($nom, $ligne->getProductName(), 'Nom figé en base.');
        self::assertSame($prix, $ligne->getUnitPriceExclVatInCents(), 'Prix figé en base.');
    }

    public function testAnonymisationDesAdressesEstPersistee(): void
    {
        $order = $this->persistOrder();
        $at = new \DateTimeImmutable('2036-01-01 00:00:00');
        $order->anonymizeAddresses($at);
        $this->em()->flush();
        $this->em()->clear();

        $relue = $this->em()->find(Order::class, $order->getId());

        self::assertNotNull($relue, 'La commande doit être retrouvée.');
        self::assertSame('BE', $relue->getShippingAddress()->getCountryCode(), 'Pays de livraison conservé.');
        self::assertSame('FR', $relue->getBillingAddress()->getCountryCode(), 'Pays de facturation conservé.');
        self::assertSame('Anonyme', $relue->getShippingAddress()->getFirstName());
        self::assertSame('', $relue->getBillingAddress()->getLine1());
        self::assertNull($relue->getShippingAddress()->getPhone());
        self::assertEquals($at, $relue->getAddressesAnonymizedAt());
    }

    public function testDeuxCommandesNePeuventPasPartagerLeMemeNumero(): void
    {
        $a = $this->persistOrder();
        $a->assignReference('CMD-2026-000001');
        $this->em()->flush();

        $utilisateur = $a->getUser();
        self::assertNotNull($utilisateur, 'La commande doit avoir un compte.');
        $b = new Order($utilisateur, Construction::snapshot(), Construction::snapshot());
        $b->assignReference('CMD-2026-000001');
        $this->em()->persist($b);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->flush();
    }

    public function testDeuxCommandesSansNumeroSontAutorisees(): void
    {
        $a = $this->persistOrder();
        $utilisateur = $a->getUser();
        self::assertNotNull($utilisateur, 'La commande doit avoir un compte.');
        $b = new Order($utilisateur, Construction::snapshot(), Construction::snapshot());
        $this->em()->persist($b);
        $this->em()->flush();

        self::assertSame(2, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM orders WHERE reference IS NULL'), 'Les paniers n\'ont pas de numéro (NULL multiples permis).');
    }
}
