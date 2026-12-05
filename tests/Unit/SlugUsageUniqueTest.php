<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Instrument;
use App\Entity\InstrumentFamily;
use App\Entity\Menu;
use App\Entity\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SlugUsageUniqueTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string<InstrumentFamily|Instrument|Menu|Product>}>
     */
    public static function entitesASlug(): iterable
    {
        yield 'famille' => [InstrumentFamily::class];
        yield 'instrument' => [Instrument::class];
        yield 'menu' => [Menu::class];
        yield 'produit' => [Product::class];
    }

    /**
     * @param class-string<InstrumentFamily|Instrument|Menu|Product> $class
     */
    #[DataProvider('entitesASlug')]
    public function testPremierAppelAccepte(string $class): void
    {
        $entity = new $class();
        $entity->setSlug('cordes');

        self::assertSame('cordes', $entity->getSlug(), 'Le premier slug doit être accepté.');
    }

    /**
     * @param class-string<InstrumentFamily|Instrument|Menu|Product> $class
     */
    #[DataProvider('entitesASlug')]
    public function testSecondAppelAvecUneAutreValeurLeveUneLogicException(string $class): void
    {
        $entity = new $class();
        $entity->setSlug('cordes');

        $this->expectException(\LogicException::class);
        $entity->setSlug('vents');
    }

    /**
     * @param class-string<InstrumentFamily|Instrument|Menu|Product> $class
     */
    #[DataProvider('entitesASlug')]
    public function testSecondAppelAvecLaMemeValeurEstAccepte(string $class): void
    {
        $entity = new $class();
        $entity->setSlug('cordes');
        $entity->setSlug('cordes');

        self::assertSame('cordes', $entity->getSlug(), 'Réécrire la même valeur est toléré.');
    }

    /**
     * @param class-string<InstrumentFamily|Instrument|Menu|Product> $class
     */
    #[DataProvider('entitesASlug')]
    public function testLeSlugInitialEstConserveApresUneTentativeRefusee(string $class): void
    {
        $entity = new $class();
        $entity->setSlug('cordes');

        try {
            $entity->setSlug('vents');
        } catch (\LogicException) {
        }

        self::assertSame('cordes', $entity->getSlug(), 'Le slug ne doit pas avoir changé.');
    }
}
