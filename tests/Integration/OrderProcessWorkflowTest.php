<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Enum\OrderStatus;
use App\Order\OrderTransition;
use App\Tests\Support\Construction;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\Registry;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Définition et matrice des transitions du workflow réel « order_process » (ADR 0003).
 */
final class OrderProcessWorkflowTest extends IntegrationTestCase
{
    /**
     * Table de l'ADR 0003 : transitions autorisées par état de départ.
     */
    private const array AUTORISEES = [
        'cart' => ['checkout', 'cancel'],
        'pending_payment' => ['pay', 'cancel'],
        'paid' => ['ship', 'refund'],
        'shipped' => ['refund'],
        'cancelled' => [],
        'refunded' => [],
    ];

    private function workflow(): WorkflowInterface
    {
        return self::getContainer()->get('state_machine.order_process');
    }

    private function commandeComplete(): Order
    {
        // Complète (ligne et port) : la garde de « checkout » ne doit pas fausser la matrice.
        $order = Construction::order();
        OrderItem::fromProduct($order, Construction::product(), 1);
        $order->applyShipping(500);

        return $order;
    }

    public function testDefinitionDuWorkflow(): void
    {
        $workflow = $this->workflow();
        $definition = $workflow->getDefinition();

        foreach (['state_machine.order_process' => true, 'workflow.order_process' => false] as $id => $attendu) {
            self::assertSame($attendu, self::getContainer()->has((string) $id), sprintf('Le service « %s » %s.', $id, $attendu ? 'doit exister (state_machine)' : 'ne doit pas exister (workflow classique)'));
        }
        self::assertEqualsCanonicalizing(array_map(static fn (OrderStatus $c): string => $c->value, OrderStatus::cases()), array_values($definition->getPlaces()));
        self::assertEqualsCanonicalizing(
            array_map(static fn (OrderTransition $t): string => $t->value, OrderTransition::cases()),
            array_values(array_unique(array_map(static fn ($t) => $t->getName(), $definition->getTransitions()))),
        );
        self::assertSame(['cart'], $definition->getInitialPlaces());
    }

    public function testLeRegistreRetrouveLeWorkflowPourUneCommande(): void
    {
        $registre = self::getContainer()->get(Registry::class);

        self::assertSame('order_process', $registre->get(Construction::order())->getName());
    }

    public function testMatriceCompleteDesTransitions(): void
    {
        foreach (OrderStatus::cases() as $etat) {
            foreach (OrderTransition::cases() as $transition) {
                $order = $this->commandeComplete();
                Construction::placerDansLEtat($order, $etat);
                $attendu = \in_array($transition->value, self::AUTORISEES[$etat->value], true);

                self::assertSame(
                    $attendu,
                    $this->workflow()->can($order, $transition->value),
                    sprintf('« %s » depuis « %s » devrait être %s.', $transition->value, $etat->value, $attendu ? 'autorisée' : 'refusée'),
                );
            }
        }
    }

    public function testCancelRefuseApresPaiement(): void
    {
        foreach ([OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded, OrderStatus::Cancelled] as $etat) {
            $order = Construction::placerDansLEtat(Construction::order(), $etat);

            self::assertFalse($this->workflow()->can($order, 'cancel'), sprintf('L\'annulation est impossible depuis « %s ».', $etat->value));
        }
    }

    public function testApplyInterditLeveUneExceptionEtLeStatutResteInchange(): void
    {
        $order = Construction::placerDansLEtat(Construction::order(), OrderStatus::Cancelled);

        try {
            $this->workflow()->apply($order, 'pay');
            self::fail('NotEnabledTransitionException attendue.');
        } catch (NotEnabledTransitionException) {
            self::assertSame(OrderStatus::Cancelled, $order->getStatus(), 'Le statut ne doit pas bouger.');
        }
    }
}
