<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ShippingRate>
 */
class ShippingRateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShippingRate::class);
    }

    /**
     * Tarif au plus grand seuil inférieur ou égal au total HT des lignes.
     */
    public function findApplicable(ShippingZone $zone, int $itemsTotalExclVatInCents): ?ShippingRate
    {
        return $this->createQueryBuilder('r')
            ->where('r.zone = :zone')
            ->andWhere('r.minItemsTotalExclVatInCents <= :total')
            ->setParameter('zone', $zone)
            ->setParameter('total', $itemsTotalExclVatInCents)
            ->orderBy('r.minItemsTotalExclVatInCents', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
