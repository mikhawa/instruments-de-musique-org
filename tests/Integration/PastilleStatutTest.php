<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Lot 4 de l'étape 12 : chaque statut de commande a sa pastille, et l'état se lit au texte (pas à la couleur seule).
 */
final class PastilleStatutTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{OrderStatus, string}>
     */
    public static function statuts(): iterable
    {
        foreach (OrderStatus::cases() as $statut) {
            // `match` exhaustif : un nouveau statut sans classe prévue est signalé.
            yield $statut->value => [$statut, match ($statut) {
                OrderStatus::PendingPayment => 'badge-pending',
                OrderStatus::Paid, OrderStatus::Shipped => 'badge-success',
                OrderStatus::Cancelled => 'badge-danger',
                OrderStatus::Cart, OrderStatus::Refunded => 'badge-neutral',
            }];
        }
    }

    #[DataProvider('statuts')]
    public function testLaPastillePorteLeLibelleEtLaClasseDuStatut(OrderStatus $statut, string $classe): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        $html = $twig->render('components/_status_badge.html.twig', ['status' => $statut]);

        self::assertSame(
            \sprintf('<span class="badge %s">%s</span>', $classe, $statut->label()),
            trim($html),
            \sprintf('Pastille incorrecte pour le statut « %s ».', $statut->value),
        );
    }
}
