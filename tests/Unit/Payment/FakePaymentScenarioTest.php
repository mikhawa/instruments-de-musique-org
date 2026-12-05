<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\Fake\FakePaymentScenario;
use PHPUnit\Framework\TestCase;

final class FakePaymentScenarioTest extends TestCase
{
    public function testLesTroisScenariosExistentAvecLeursValeursDeFormulaire(): void
    {
        self::assertSame(['succes', 'echec', 'abandon'], array_map(static fn (FakePaymentScenario $s): string => $s->value, FakePaymentScenario::cases()));
    }

    public function testChaqueScenarioADesLibelleDistinctEtNonVide(): void
    {
        $libelles = array_map(static fn (FakePaymentScenario $s): string => $s->label(), FakePaymentScenario::cases());

        self::assertCount(3, array_unique($libelles));
        foreach ($libelles as $libelle) {
            self::assertNotSame('', $libelle);
        }
        self::assertSame('Simuler un succès', FakePaymentScenario::Success->label());
    }
}
