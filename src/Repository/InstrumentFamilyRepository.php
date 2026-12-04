<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InstrumentFamily;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<InstrumentFamily>
 */
class InstrumentFamilyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InstrumentFamily::class);
    }

    /**
     * @return list<InstrumentFamily>
     */
    public function findPublished(): array
    {
        return $this->createQueryBuilder('f')
            ->where('f.isPublished = true')
            ->orderBy('f.position', 'ASC')
            ->addOrderBy('f.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Famille publiée avec ses instruments publiés (triés par position), en une seule requête.
     */
    public function findPublishedWithInstruments(string $slug): ?InstrumentFamily
    {
        return $this->createQueryBuilder('f')
            ->leftJoin('f.instruments', 'i', 'WITH', 'i.isPublished = true')
            ->addSelect('i')
            ->where('f.slug = :slug')
            ->andWhere('f.isPublished = true')
            ->setParameter('slug', $slug)
            ->orderBy('i.position', 'ASC')
            ->addOrderBy('i.name', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }
}
