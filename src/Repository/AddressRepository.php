<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Address;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\NoResultException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Address>
 */
class AddressRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Address::class);
    }

    /**
     * Résout une adresse limitée à son propriétaire : un identifiant valide d'un autre client ne renvoie rien.
     */
    public function findOneOwnedBy(Uuid|string $id, User $user): ?Address
    {
        if (\is_string($id)) {
            if (!Uuid::isValid($id)) {
                return null;
            }
            $id = Uuid::fromString($id);
        }

        return $this->createQueryBuilder('a')
            ->andWhere('a.id = :id')
            ->andWhere('a.user = :user')
            ->setParameter('id', $id, 'uuid')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<Address>
     */
    public function findByUser(User $user): array
    {
        /** @var list<Address> $result */
        $result = $this->createQueryBuilder('a')
            ->andWhere('a.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->orderBy('a.createdAt', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function countByUser(User $user): int
    {
        try {
            return (int) $this->createQueryBuilder('a')
                ->select('COUNT(a.id)')
                ->andWhere('a.user = :user')
                ->setParameter('user', $user->getId(), 'uuid')
                ->getQuery()
                ->getSingleScalarResult();
        } catch (NoResultException) {
            return 0;
        }
    }
}
