<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Instrument;
use App\Entity\InstrumentFamily;
use App\Entity\MenuItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MenuItem>
 */
class MenuItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MenuItem::class);
    }

    public function countByTargetFamily(InstrumentFamily $family): int
    {
        return (int) $this->createQueryBuilder('it')
            ->select('COUNT(it.id)')
            ->where('it.targetFamily = :family')
            ->setParameter('family', $family)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countByTargetInstrument(Instrument $instrument): int
    {
        return (int) $this->createQueryBuilder('it')
            ->select('COUNT(it.id)')
            ->where('it.targetInstrument = :instrument')
            ->setParameter('instrument', $instrument)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
