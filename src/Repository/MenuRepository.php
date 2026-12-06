<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InstrumentFamily;
use App\Entity\Menu;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Menu>
 */
class MenuRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Menu::class);
    }

    /**
     * Menu publié avec ses entrées publiées et leurs cibles, en une seule requête.
     * Le filtrage des cibles non publiées est fait par l'appelant (MenuItemVisibility).
     */
    public function findPublishedWithItems(string $slug): ?Menu
    {
        return $this->createQueryBuilder('m')
            ->leftJoin('m.items', 'it', 'WITH', 'it.isPublished = true')
            ->addSelect('it')
            ->leftJoin('it.targetFamily', 'tf')
            ->addSelect('tf')
            ->leftJoin('it.targetInstrument', 'ti')
            ->addSelect('ti')
            ->leftJoin('ti.family', 'tif')
            ->addSelect('tif')
            ->where('m.slug = :slug')
            ->andWhere('m.isPublished = true')
            ->setParameter('slug', $slug)
            ->orderBy('it.position', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findPublishedSlugByFamily(InstrumentFamily $family): ?string
    {
        $slug = $this->createQueryBuilder('m')
            ->select('m.slug')
            ->where('m.family = :family')
            ->andWhere('m.isPublished = true')
            ->setParameter('family', $family)
            ->orderBy('m.position', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $slug['slug'] ?? null;
    }

    public function countByFamily(InstrumentFamily $family): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.slug)')
            ->where('m.family = :family')
            ->setParameter('family', $family)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
