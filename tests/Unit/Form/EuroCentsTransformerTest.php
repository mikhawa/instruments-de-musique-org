<?php

declare(strict_types=1);

namespace App\Tests\Unit\Form;

use App\Form\DataTransformer\EuroCentsTransformer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Exception\TransformationFailedException;

final class EuroCentsTransformerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function saisiesValides(): iterable
    {
        yield 'virgule' => ['19,99', 1999];
        yield 'point' => ['19.99', 1999];
        yield 'une décimale' => ['0,5', 50];
        yield 'zéro' => ['0', 0];
        yield 'entier' => ['12', 1200];
        yield 'espaces' => ['1 234,56', 123456];
        yield 'maximum' => ['9999999,99', 999999999];
    }

    #[DataProvider('saisiesValides')]
    public function testReverseTransformValide(string $saisie, int $centimes): void
    {
        self::assertSame($centimes, (new EuroCentsTransformer())->reverseTransform($saisie));
    }

    public function testVideOuNullDonneNull(): void
    {
        $transformer = new EuroCentsTransformer();
        self::assertNull($transformer->reverseTransform(''));
        self::assertNull($transformer->reverseTransform('  '));
        self::assertNull($transformer->reverseTransform(null));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function saisiesInvalides(): iterable
    {
        yield 'trois décimales' => ['19,999'];
        yield 'négatif' => ['-1'];
        yield 'exposant' => ['1e3'];
        yield 'texte' => ['abc'];
        yield 'virgule finale' => ['19,'];
        yield 'trop grand' => ['12345678'];
    }

    #[DataProvider('saisiesInvalides')]
    public function testReverseTransformInvalide(string $saisie): void
    {
        $this->expectException(TransformationFailedException::class);

        (new EuroCentsTransformer())->reverseTransform($saisie);
    }

    public function testTransform(): void
    {
        $transformer = new EuroCentsTransformer();
        self::assertSame('', $transformer->transform(null));
        self::assertSame('19,99', $transformer->transform(1999));
        self::assertSame('0,05', $transformer->transform(5));
        self::assertSame('12,00', $transformer->transform(1200));
        self::assertSame('0,00', $transformer->transform(0));
    }

    public function testAllerRetour(): void
    {
        $transformer = new EuroCentsTransformer();
        foreach ([0, 1, 99, 100, 1999, 123456] as $centimes) {
            self::assertSame($centimes, $transformer->reverseTransform($transformer->transform($centimes)));
        }
    }
}
