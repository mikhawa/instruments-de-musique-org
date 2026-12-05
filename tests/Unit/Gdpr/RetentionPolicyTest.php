<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gdpr;

use App\Gdpr\RetentionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RetentionPolicyTest extends TestCase
{
    private static function bruxelles(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('Europe/Brussels'));
    }

    /**
     * @return iterable<string, array{\DateTimeImmutable, int, \DateTimeImmutable}>
     */
    public static function casDelaiLegal(): iterable
    {
        yield 'mi-janvier 2037, 10 ans' => [self::bruxelles('2037-01-15 10:00:00'), 10, self::bruxelles('2027-01-01 00:00:00')];
        yield '31 décembre 2036 23:30 Bruxelles' => [self::bruxelles('2036-12-31 23:30:00'), 10, self::bruxelles('2026-01-01 00:00:00')];
        yield '31 décembre 2036 23:30 UTC = 1er janvier 2037 à Bruxelles' => [new \DateTimeImmutable('2036-12-31 23:30:00', new \DateTimeZone('UTC')), 10, self::bruxelles('2027-01-01 00:00:00')];
    }

    #[DataProvider('casDelaiLegal')]
    public function testLimiteDuDelaiLegal(\DateTimeImmutable $maintenant, int $annees, \DateTimeImmutable $attendue): void
    {
        $limite = RetentionPolicy::paidOrdersCutoff($maintenant, $annees);

        self::assertSame($attendue->getTimestamp(), $limite->getTimestamp(), 'La limite est le 1er janvier à 00:00 (Bruxelles).');
    }

    public function testDelaiLegalNulLeveUneException(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RetentionPolicy::paidOrdersCutoff(new \DateTimeImmutable(), 0);
    }

    public function testLimiteDuDelaiCourtDouzeMois(): void
    {
        $limite = RetentionPolicy::unpaidOrdersCutoff(self::bruxelles('2027-03-15 10:00:00'), 12);

        self::assertSame(self::bruxelles('2026-03-15 10:00:00')->getTimestamp(), $limite->getTimestamp(), 'Douze mois avant, à la même heure.');
    }

    public function testLimiteDuDelaiCourtUnMois(): void
    {
        $limite = RetentionPolicy::unpaidOrdersCutoff(self::bruxelles('2027-03-15 10:00:00'), 1);

        self::assertSame(self::bruxelles('2027-02-15 10:00:00')->getTimestamp(), $limite->getTimestamp(), 'Un mois avant.');
    }

    #[DataProvider('delaisCourtsInvalides')]
    public function testDelaiCourtInvalideLeveUneException(int $mois): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RetentionPolicy::unpaidOrdersCutoff(new \DateTimeImmutable(), $mois);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function delaisCourtsInvalides(): iterable
    {
        yield 'zéro' => [0];
        yield 'négatif' => [-3];
    }
}
