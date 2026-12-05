<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Cart\CartLine;
use App\Cart\CartTotals;
use App\Entity\OrderItem;
use App\Service\CartService;
use App\Tests\Support\Construction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Montants du panier : identiques à ceux d'un OrderItem (centimes entiers, TVA arrondie par ligne).
 */
final class CartLineTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int, int, int, int}>
     */
    public static function montants(): iterable
    {
        // prix HT, taux, quantité, HT ligne, TVA ligne, TTC ligne
        yield 'taux 0' => [1999, 0, 3, 5997, 0, 5997];
        yield 'taux 6 %' => [1000, 600, 2, 2000, 120, 2120];
        yield 'taux 12 %' => [2500, 1200, 1, 2500, 300, 2800];
        yield 'taux 21 %' => [1999, 2100, 3, 5997, 1259, 7256];
        yield 'arrondi au demi supérieur (0,5)' => [250, 2100, 1, 250, 53, 303]; // 52,5 -> 53
        yield 'arrondi inférieur (0,37)' => [5997, 2100, 1, 5997, 1259, 7256];
    }

    #[DataProvider('montants')]
    public function testMontantsDeLigneEgauxACeuxDUnOrderItem(int $prix, int $taux, int $quantite, int $ht, int $tva, int $ttc): void
    {
        $product = Construction::product('violon-ancien', $prix, $taux);
        $line = new CartLine($product, $quantite);
        $item = OrderItem::fromProduct(Construction::order(), $product, $quantite);

        self::assertSame($ht, $line->lineTotalExclVatInCents, 'HT de ligne attendu en centimes.');
        self::assertSame($tva, $line->lineVatInCents, 'TVA de ligne arrondie au demi supérieur.');
        self::assertSame($ttc, $line->lineTotalInclVatInCents, 'TTC de ligne = HT + TVA.');
        self::assertSame($item->getLineTotalExclVatInCents(), $line->lineTotalExclVatInCents, 'HT identique à OrderItem.');
        self::assertSame($item->getLineVatInCents(), $line->lineVatInCents, 'TVA identique à OrderItem.');
        self::assertSame($item->getLineTotalInclVatInCents(), $line->lineTotalInclVatInCents, 'TTC identique à OrderItem.');
    }

    public function testLesTotauxSontLesSommesDesLignesSansRecalculGlobal(): void
    {
        $lines = [
            new CartLine(Construction::product('a-un', 1999, 2100), 3), // 5997 / 1259 / 7256
            new CartLine(Construction::product('b-deux', 1000, 600), 2), // 2000 / 120 / 2120
            new CartLine(Construction::product('c-trois', 250, 2100), 1), // 250 / 53 / 303
        ];

        $reflection = new \ReflectionClass(CartService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $totals = $service->getTotals($lines);

        self::assertInstanceOf(CartTotals::class, $totals);
        self::assertSame(8247, $totals->totalExclVatInCents, 'Total HT = somme des HT de ligne.');
        self::assertSame(1432, $totals->vatInCents, 'TVA totale = somme des TVA de ligne (arrondies par ligne).');
        self::assertSame(9679, $totals->totalInclVatInCents, 'Total TTC = somme des TTC de ligne.');
        self::assertSame(6, $totals->itemCount, 'Nombre d\'articles = somme des quantités.');
    }

    public function testTotauxDUnPanierVide(): void
    {
        $service = (new \ReflectionClass(CartService::class))->newInstanceWithoutConstructor();
        $totals = $service->getTotals([]);

        self::assertSame(0, $totals->totalInclVatInCents);
        self::assertSame(0, $totals->itemCount);
    }
}
