<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Twig\MoneyExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyExtensionTest extends TestCase
{
    /**
     * @return iterable<string, array{?int, string}>
     */
    public static function montants(): iterable
    {
        yield 'zéro' => [0, "0,00\u{00A0}€"];
        yield 'null traité comme zéro' => [null, "0,00\u{00A0}€"];
        yield 'cinq centimes' => [5, "0,05\u{00A0}€"];
        yield 'un euro' => [100, "1,00\u{00A0}€"];
        yield '19,99' => [1999, "19,99\u{00A0}€"];
        yield 'grand montant' => [123456789, "1\u{202F}234\u{202F}567,89\u{00A0}€"];
        yield 'négatif' => [-1999, "-19,99\u{00A0}€"];
        yield 'négatif inférieur à un euro' => [-5, "-0,05\u{00A0}€"];
    }

    #[DataProvider('montants')]
    public function testFormatDesCentimes(?int $centimes, string $attendu): void
    {
        self::assertSame($attendu, (new MoneyExtension())->format($centimes), "Formatage incorrect de $centimes centimes.");
    }
}
