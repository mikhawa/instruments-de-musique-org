<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * @return list<Product>
     */
    public function findPublished(): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.instrument', 'i')
            ->leftJoin('i.family', 'f')
            ->addSelect('i', 'f')
            ->where('p.isPublished = true')
            ->orderBy('p.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findPublishedBySlug(string $slug): ?Product
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.instrument', 'i')
            ->addSelect('i')
            ->where('p.slug = :slug')
            ->andWhere('p.isPublished = true')
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Produits publiés dont le slug figure dans la liste, en une seule requête.
     *
     * @param list<string> $slugs
     *
     * @return list<Product>
     */
    public function findPublishedBySlugs(array $slugs): array
    {
        if ([] === $slugs) {
            return [];
        }

        return $this->createQueryBuilder('p')
            ->where('p.slug IN (:slugs)')
            ->andWhere('p.isPublished = true')
            ->setParameter('slugs', $slugs)
            ->getQuery()
            ->getResult();
    }

    /**
     * Niveaux de stock par slug, lus SANS verrou (SQL natif).
     *
     * @param list<string> $slugs
     *
     * @return array<string, int>
     */
    public function findStockLevels(array $slugs): array
    {
        return $this->readStockLevels($slugs, false);
    }

    /**
     * Niveaux de stock par slug, avec verrou de ligne (FOR UPDATE, slugs triés).
     *
     * @param list<string> $slugs
     *
     * @return array<string, int>
     *
     * @throws \LogicException hors transaction
     */
    public function lockStockLevels(array $slugs): array
    {
        if (!$this->getEntityManager()->getConnection()->isTransactionActive()) {
            throw new \LogicException('Le verrouillage du stock exige une transaction active.');
        }

        return $this->readStockLevels($slugs, true);
    }

    /**
     * Décrémente le stock si la quantité est disponible (UPDATE conditionnel) ; false si aucune ligne n'est modifiée.
     */
    public function decrementStock(string $slug, int $quantity): bool
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à retirer doit être positive.');
        }

        $modifiees = $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE product SET stock = stock - :q WHERE slug = :s AND stock >= :q',
            ['q' => $quantity, 's' => $slug],
        );

        return 1 === $modifiees;
    }

    /**
     * @param list<string> $slugs
     *
     * @return array<string, int>
     */
    private function readStockLevels(array $slugs, bool $lock): array
    {
        if ([] === $slugs) {
            return [];
        }

        $sql = 'SELECT slug, stock FROM product WHERE slug IN (:slugs) ORDER BY slug'.($lock ? ' FOR UPDATE' : '');
        $levels = [];
        foreach ($this->getEntityManager()->getConnection()->fetchAllKeyValue($sql, ['slugs' => $slugs], ['slugs' => ArrayParameterType::STRING]) as $slug => $stock) {
            $levels[(string) $slug] = (int) $stock;
        }

        return $levels;
    }

    /**
     * Écrit le niveau de stock (ajustement d'administration) sans toucher à `updated_at` : à appeler sous verrou.
     *
     * @throws \LogicException           hors transaction
     * @throws \InvalidArgumentException stock hors de [0, 4294967295]
     */
    public function setStockLevel(string $slug, int $stock): void
    {
        if (!$this->getEntityManager()->getConnection()->isTransactionActive()) {
            throw new \LogicException('L\'écriture du stock exige une transaction active.');
        }
        if ($stock < 0 || $stock > 4294967295) {
            throw new \InvalidArgumentException('Le stock doit être compris entre 0 et 4 294 967 295.');
        }

        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE product SET stock = :stock WHERE slug = :s',
            ['stock' => $stock, 's' => $slug],
        );
    }

    /**
     * Nombre de produits publiés épuisés (tableau de bord).
     */
    public function countPublishedOutOfStock(): int
    {
        return (int) $this->createQueryBuilder('p')
            ->select('COUNT(p.slug)')
            ->where('p.isPublished = true')
            ->andWhere('p.stock = 0')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
