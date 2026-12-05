<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Inventory\InsufficientStockException;
use App\Inventory\StockKeeper;
use App\Repository\ProductRepository;
use App\Tests\Support\IntegrationTestCase;

final class StockKeeperTest extends IntegrationTestCase
{
    private function gardien(): StockKeeper
    {
        return self::getContainer()->get(StockKeeper::class);
    }

    private function stock(string $slug): int
    {
        return (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $slug]);
    }

    public function testApercuSansRuptureRenvoieUneListeVide(): void
    {
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, ProductFactory::createOne(['stock' => 10]), 3);

        self::assertSame([], $this->gardien()->previewShortages($order));
    }

    public function testApercuSignaleLaRuptureSansVerrouNiTransaction(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);
        $this->connection()->executeStatement('UPDATE product SET stock = 2 WHERE slug = :s', ['s' => $produit->getSlug()]);

        $ruptures = $this->gardien()->previewShortages($order);

        self::assertCount(1, $ruptures);
        self::assertSame(3, $ruptures[0]->requested);
        self::assertSame(2, $ruptures[0]->available);
        self::assertFalse($this->connection()->isTransactionActive(), 'L\'aperçu n\'ouvre aucune transaction.');
    }

    public function testApercuUnProduitDepublieEnStockNEstPasUneRupture(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 3);
        $this->connection()->executeStatement('UPDATE product SET is_published = 0 WHERE slug = :s', ['s' => $produit->getSlug()]);

        self::assertSame([], $this->gardien()->previewShortages($order));
    }

    public function testVerrouillerHorsTransactionEstRefuse(): void
    {
        $order = $this->passerCommande();

        $this->expectException(\LogicException::class);
        $this->gardien()->lockAndFindShortages($order);
    }

    public function testRetirerHorsTransactionEstRefuse(): void
    {
        $order = $this->passerCommande();

        $this->expectException(\LogicException::class);
        $this->gardien()->withdraw($order);
    }

    public function testRetirerDecrementeLeStockDansLaTransaction(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 4);

        $this->em()->wrapInTransaction(fn () => $this->gardien()->withdraw($order));

        self::assertSame(6, $this->stock((string) $produit->getSlug()));
    }

    public function testRetirerAuDelaDuStockLeveLeFiletEtLaissePartirLeRollback(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $order = $this->passerCommande(null, OrderStatus::PendingPayment, $produit, 4);
        $this->connection()->executeStatement('UPDATE product SET stock = 3 WHERE slug = :s', ['s' => $produit->getSlug()]);

        try {
            $this->connection()->beginTransaction();
            $this->gardien()->withdraw($order);
            self::fail('InsufficientStockException attendue.');
        } catch (InsufficientStockException) {
            $this->connection()->rollBack();
        }

        self::assertSame(3, $this->stock((string) $produit->getSlug()), 'Aucun stock négatif ni retrait partiel.');
    }

    public function testDecrementStockRefuseUneQuantiteNulle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        self::getContainer()->get(ProductRepository::class)->decrementStock('peu-importe', 0);
    }

    public function testDecrementStockRenvoieFalseSiLeStockEstInsuffisantOuLeProduitInconnu(): void
    {
        $produit = ProductFactory::createOne(['stock' => 2]);
        $repo = self::getContainer()->get(ProductRepository::class);

        self::assertFalse($repo->decrementStock((string) $produit->getSlug(), 3));
        self::assertFalse($repo->decrementStock('slug-inexistant', 1));
        self::assertTrue($repo->decrementStock((string) $produit->getSlug(), 2));
        self::assertSame(0, $this->stock((string) $produit->getSlug()));
    }
}
