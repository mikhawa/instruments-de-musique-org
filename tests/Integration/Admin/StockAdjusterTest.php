<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Inventory\StockAdjuster;
use App\Inventory\StockAdjustmentResult;
use App\Tests\Support\IntegrationTestCase;

final class StockAdjusterTest extends IntegrationTestCase
{
    private function ajusteur(): StockAdjuster
    {
        return self::getContainer()->get(StockAdjuster::class);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]);
    }

    public function testAjustementReussi(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $avant = $this->connection()->fetchOne('SELECT updated_at FROM product WHERE slug = :s', ['s' => $produit->getSlug()]);

        $resultat = $this->ajusteur()->adjust((string) $produit->getSlug(), 10, 25, UserFactory::createOne());

        self::assertSame(StockAdjustmentResult::Adjusted, $resultat->result);
        self::assertSame(25, $this->stock($produit));
        self::assertSame($avant, $this->connection()->fetchOne('SELECT updated_at FROM product WHERE slug = :s', ['s' => $produit->getSlug()]), 'updated_at est inchangé.');
    }

    public function testStockModifieEntreTemps(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $this->connection()->executeStatement('UPDATE product SET stock = 7 WHERE slug = :s', ['s' => $produit->getSlug()]);

        $resultat = $this->ajusteur()->adjust((string) $produit->getSlug(), 10, 25, UserFactory::createOne());

        self::assertSame(StockAdjustmentResult::StockChanged, $resultat->result);
        self::assertSame(7, $resultat->currentStock);
        self::assertSame(7, $this->stock($produit), 'Aucune écriture.');
    }

    public function testStockIdentique(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $resultat = $this->ajusteur()->adjust((string) $produit->getSlug(), 10, 10, UserFactory::createOne());

        self::assertSame(StockAdjustmentResult::Unchanged, $resultat->result);
        self::assertSame(10, $this->stock($produit));
    }

    public function testProduitDisparu(): void
    {
        $resultat = $this->ajusteur()->adjust('produit-inexistant', 1, 2, UserFactory::createOne());

        self::assertSame(StockAdjustmentResult::ProductGone, $resultat->result);
    }

    public function testStockNegatifRefuse(): void
    {
        $produit = ProductFactory::createOne(['stock' => 10]);

        $this->expectException(\InvalidArgumentException::class);

        $this->ajusteur()->adjust((string) $produit->getSlug(), 10, -1, UserFactory::createOne());
    }
}
