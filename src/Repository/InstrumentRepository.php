<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Instrument;
use App\Entity\InstrumentFamily;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Instrument>
 */
class InstrumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Instrument::class);
    }

    /**
     * Instrument publié dont la famille est elle aussi publiée, avec ses produits publiés.
     */
    public function findPublishedWithProducts(string $slug): ?Instrument
    {
        return $this->createQueryBuilder('i')
            ->innerJoin('i.family', 'f')
            ->addSelect('f')
            ->leftJoin('i.products', 'p', 'WITH', 'p.isPublished = true')
            ->addSelect('p')
            ->where('i.slug = :slug')
            ->andWhere('i.isPublished = true')
            ->andWhere('f.isPublished = true')
            ->setParameter('slug', $slug)
            ->orderBy('p.name', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countByFamily(InstrumentFamily $family): int
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.slug)')
            ->where('i.family = :family')
            ->setParameter('family', $family)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
