<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Inventory\StockShortage;
use PHPUnit\Framework\TestCase;

final class StockShortageTest extends TestCase
{
    public function testLeMessageIndiqueLesQuantitesDemandeesEtDisponibles(): void
    {
        $rupture = new StockShortage('Violon ancien', 'violon-ancien', 3, 1);

        self::assertSame('Violon ancien : 3 demandé(s), 1 disponible(s).', $rupture->message());
    }

    public function testUnProduitSupprimeEstPresenteCommeNEtantPlusEnVente(): void
    {
        $rupture = new StockShortage('Violon ancien', null, 2, 0);

        self::assertSame('Violon ancien n\'est plus en vente.', $rupture->message());
    }
}
