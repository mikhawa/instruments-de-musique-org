<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\OrderItem;
use App\Tests\Support\Construction;
use PHPUnit\Framework\TestCase;

final class OrderItemTest extends TestCase
{
    public function testMontantsDeLigneFigesAuConstructeur(): void
    {
        $item = new OrderItem(Construction::order(), null, 'Violon', null, 1999, 2100, 3);

        self::assertSame(5997, $item->getLineTotalExclVatInCents(), 'HT ligne = HT unitaire x quantité.');
        self::assertSame(1259, $item->getLineVatInCents(), 'TVA arrondie par ligne : 5997 x 21 % = 1259,37 -> 1259.');
        self::assertSame(7256, $item->getLineTotalInclVatInCents(), 'TTC ligne = HT + TVA.');
    }

    public function testFromProductCopieNomImagePrixEtTaux(): void
    {
        $order = Construction::order();
        $product = Construction::product('harpe-celtique', 25000, 600, 'Harpe celtique');

        $item = OrderItem::fromProduct($order, $product, 2);

        self::assertSame('Harpe celtique', $item->getProductName());
        self::assertSame('harpe-celtique.jpg', $item->getProductImage());
        self::assertSame(25000, $item->getUnitPriceExclVatInCents());
        self::assertSame(600, $item->getVatRateBasisPoints());
        self::assertSame(2, $item->getQuantity());
        self::assertSame($product, $item->getProduct(), 'Le lien de traçabilité vers le produit est conservé.');
        self::assertCount(1, $order->getItems(), 'La ligne est ajoutée à la commande.');
    }

    public function testModifierLeProduitNeChangePasLeSnapshot(): void
    {
        $product = Construction::product('violon-ancien', 1999, 2100, 'Violon ancien');
        $item = OrderItem::fromProduct(Construction::order(), $product, 1);

        $product->setName('Autre nom')->setPriceExclVatInCents(99999)->setVatRateBasisPoints(0)->setImageFilename('nouvelle.png');

        self::assertSame('Violon ancien', $item->getProductName(), 'Le nom doit rester figé.');
        self::assertSame('violon-ancien.jpg', $item->getProductImage(), 'L\'image doit rester figée.');
        self::assertSame(1999, $item->getUnitPriceExclVatInCents(), 'Le prix doit rester figé.');
        self::assertSame(2100, $item->getVatRateBasisPoints(), 'Le taux doit rester figé.');
        self::assertSame(1999, $item->getLineTotalExclVatInCents(), 'Les montants de ligne doivent rester figés.');
        self::assertSame(2419, $item->getLineTotalInclVatInCents(), 'Le TTC de ligne doit rester figé.');
    }

    public function testLesChampsDeLaLigneSontEnLectureSeule(): void
    {
        $reflection = new \ReflectionClass(OrderItem::class);
        foreach (['productName', 'productImage', 'unitPriceExclVatInCents', 'vatRateBasisPoints', 'quantity', 'lineTotalExclVatInCents', 'lineVatInCents', 'lineTotalInclVatInCents'] as $property) {
            self::assertTrue($reflection->getProperty($property)->isReadOnly(), \sprintf('La propriété %s doit être readonly.', $property));
        }
    }
}
