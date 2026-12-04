<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Pricing\Vat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VatTest extends TestCase
{
    public function testTvaDe1999CentimesA21PourCentVaut420(): void
    {
        self::assertSame(420, Vat::amount(1999, 2100), '19,99 € HT à 21 % doit donner 4,20 € de TVA.');
    }

    public function testDemiExactEstArrondiAuSuperieur(): void
    {
        self::assertSame(1, Vat::amount(50, 100), '0,5 centime doit être arrondi à 1.');
        self::assertSame(2, Vat::amount(150, 100), '1,5 centime doit être arrondi à 2.');
        self::assertSame(0, Vat::amount(49, 100), '0,49 centime doit être arrondi à 0.');
    }

    public function testTauxZeroDonneTvaNulle(): void
    {
        self::assertSame(0, Vat::amount(123456, 0), 'Un taux de 0 ne génère aucune TVA.');
    }

    public function testMontantNulDonneTvaNulle(): void
    {
        self::assertSame(0, Vat::amount(0, 2100), 'Un montant nul ne génère aucune TVA.');
    }

    public function testGrandsMontantsSansDepassementNiFlottant(): void
    {
        $result = Vat::amount(2_000_000_000, 2100);

        self::assertSame(420_000_000, $result, 'Vingt millions d\'euros HT à 21 % : 4,2 millions de TVA exacts.');
        self::assertIsInt($result, 'Le résultat doit rester un entier (pas de float).');
    }

    public function testUnSeulTauxDonneUneSeulePartEgaleAuPort(): void
    {
        self::assertSame([2100 => 1000], Vat::splitShipping(1000, [2100 => 7777]), 'Un seul taux reçoit tout le port.');
    }

    public function testDeuxTauxSontVentilesAuProrata(): void
    {
        $parts = Vat::splitShipping(1000, [2100 => 10000, 600 => 5000]);

        self::assertSame([2100 => 667, 600 => 333], $parts, 'Le port doit être ventilé 667 / 333.');
    }

    public function testRestesEgauxDepartagesVersLeTauxLePlusEleve(): void
    {
        // Bases égales, port impair : le centime résiduel va au taux le plus élevé, quel que soit l'ordre d'entrée.
        self::assertSame([2100 => 2, 600 => 1], Vat::splitShipping(3, [600 => 100, 2100 => 100]), 'Le taux le plus élevé doit recevoir le centime.');
        self::assertSame([2100 => 2, 600 => 1], Vat::splitShipping(3, [2100 => 100, 600 => 100]), 'L\'ordre d\'entrée ne doit pas influer.');
    }

    public function testPortNulOuBaseNulleNeDonneAucunePart(): void
    {
        self::assertSame([], Vat::splitShipping(0, [2100 => 5000]), 'Port 0 : aucune part.');
        self::assertSame([], Vat::splitShipping(500, []), 'Aucune base : aucune part.');
    }

    /**
     * @return iterable<string, array{int, array<int, int>}>
     */
    public static function jeuxDePortVaries(): iterable
    {
        yield 'un taux' => [499, [2100 => 1999]];
        yield 'deux taux' => [1000, [2100 => 10000, 600 => 5000]];
        yield 'trois taux' => [999, [2100 => 3333, 1200 => 3333, 600 => 3334]];
        yield 'quatre taux dont zéro' => [1, [0 => 100, 600 => 100, 1200 => 100, 2100 => 100]];
        yield 'port impair bases égales' => [7, [600 => 500, 2100 => 500]];
        yield 'port supérieur aux bases' => [100000, [2100 => 1, 600 => 2]];
        yield 'bases premières entre elles' => [1234, [2100 => 7919, 600 => 104729, 1200 => 1299709]];
        yield 'très grand port' => [1_999_999_999, [2100 => 123456789, 600 => 987654321]];
        yield 'port de 1 centime' => [1, [2100 => 999, 600 => 1]];
    }

    /**
     * @param array<int, int> $bases
     */
    #[DataProvider('jeuxDePortVaries')]
    public function testSommeDesPartsEgaleLePort(int $port, array $bases): void
    {
        $parts = Vat::splitShipping($port, $bases);

        self::assertSame($port, array_sum($parts), 'La somme des parts doit être exactement égale au port.');
        foreach ($parts as $rate => $part) {
            self::assertArrayHasKey($rate, $bases, 'Une part ne peut exister que pour un taux présent.');
            self::assertGreaterThan(0, $part, 'Les parts nulles ne doivent pas être retournées.');
        }
    }

    public function testSommeDesPartsSurBalayageExhaustifDePetitsPorts(): void
    {
        for ($port = 1; $port <= 60; ++$port) {
            for ($a = 1; $a <= 7; ++$a) {
                for ($b = 1; $b <= 7; ++$b) {
                    $parts = Vat::splitShipping($port, [2100 => $a * 111, 600 => $b * 97, 1200 => 50]);
                    self::assertSame($port, array_sum($parts), \sprintf('Port %d, bases %d/%d : somme des parts incorrecte.', $port, $a, $b));
                }
            }
        }
    }
}
