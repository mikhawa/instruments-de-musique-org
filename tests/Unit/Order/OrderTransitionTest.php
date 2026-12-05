<?php

declare(strict_types=1);

namespace App\Tests\Unit\Order;

use App\Order\OrderTransition;
use PHPUnit\Framework\TestCase;

final class OrderTransitionTest extends TestCase
{
    public function testLesValeursDeLEnumSontExactementCellesDuWorkflow(): void
    {
        $valeurs = array_map(static fn (OrderTransition $t): string => $t->value, OrderTransition::cases());

        self::assertSame(['checkout', 'pay', 'ship', 'cancel', 'refund'], $valeurs, 'Les noms de transition doivent correspondre à config/packages/workflow.yaml.');
    }

    public function testChaqueTransitionADesLibelleNonVide(): void
    {
        foreach (OrderTransition::cases() as $transition) {
            self::assertNotSame('', $transition->label(), sprintf('La transition « %s » doit avoir un libellé.', $transition->value));
        }
    }
}
