<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Base des tests d'intégration : base de test reconstruite par les migrations (Foundry, mode « migrate »),
 * ce qui embarque les contraintes CHECK écrites à la main.
 */
abstract class IntegrationTestCase extends KernelTestCase
{
    use CreeDesCommandes;
    use ResetDatabase;

    protected function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function connection(): Connection
    {
        return $this->em()->getConnection();
    }

    /**
     * Commande « cart » persistée : une ligne de 2 produits à 1999 HT (21 %) et 500 de port HT.
     */
    protected function persistOrder(): Order
    {
        $order = new Order(UserFactory::createOne(), Construction::snapshot(), Construction::snapshot('FR'));
        OrderItem::fromProduct($order, ProductFactory::createOne(['priceExclVatInCents' => 1999]), 2);
        OrderItem::fromProduct($order, ProductFactory::createOne(['priceExclVatInCents' => 1000, 'vatRateBasisPoints' => 600]), 1);
        $order->applyShipping(500);

        $this->em()->persist($order);
        $this->em()->flush();

        return $order;
    }
}
