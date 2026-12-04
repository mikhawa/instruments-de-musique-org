<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\OrderShippingVatShare;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderShippingVatShare>
 */
class OrderShippingVatShareRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderShippingVatShare::class);
    }
}
