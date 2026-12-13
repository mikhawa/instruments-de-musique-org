<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Twig\VatRateExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VatRateExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function taux(): iterable
    {
        yield 'zéro' => [0, "0\u{00A0}%"];
        yield '21 %' => [2100, "21\u{00A0}%"];
        yield '5,5 %' => [550, "5,5\u{00A0}%"];
        yield '6 %' => [600, "6\u{00A0}%"];
        yield '12,5 %' => [1250, "12,5\u{00A0}%"];
        yield '8,25 %' => [825, "8,25\u{00A0}%"];
        yield 'un point de base' => [1, "0,01\u{00A0}%"];
        yield '0,1 %' => [10, "0,1\u{00A0}%"];
    }

    #[DataProvider('taux')]
    public function testFormatDuTaux(int $pointsDeBase, string $attendu): void
    {
        self::assertSame($attendu, (new VatRateExtension())->format($pointsDeBase), "Formatage incorrect de $pointsDeBase points de base.");
    }

    public function testTauxNegatifRefuse(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new VatRateExtension())->format(-1);
    }
}
