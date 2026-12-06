<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    /**
     * Commandes passées (hors panier) d'un client, les plus récentes d'abord.
     *
     * @return list<Order>
     */
    public function findPlacedByUser(User $user): array
    {
        /** @var list<Order> $orders */
        $orders = $this->createQueryBuilder('o')
            ->andWhere('o.user = :user')
            ->andWhere('o.status <> :cart')
            ->setParameter('user', $user->getId(), 'uuid')
            ->setParameter('cart', OrderStatus::Cart)
            ->orderBy('o.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $orders;
    }

    /**
     * Commande avec ses lignes et ventilations de TVA du port (évite les requêtes N+1 à l'affichage).
     */
    public function findOneWithDetails(Uuid|string $id): ?Order
    {
        $uuid = $id instanceof Uuid ? $id : (Uuid::isValid($id) ? Uuid::fromString($id) : null);
        if (null === $uuid) {
            return null;
        }

        return $this->createQueryBuilder('o')
            ->leftJoin('o.items', 'i')->addSelect('i')
            ->leftJoin('o.shippingVatShares', 's')->addSelect('s')
            ->andWhere('o.id = :id')
            ->setParameter('id', $uuid, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Commandes d'un client verrouillées en écriture (anonymisation du compte, lot 5) : à appeler dans une transaction.
     *
     * @return list<Order>
     */
    public function findByUserForUpdate(User $user): array
    {
        /** @var list<Order> $orders */
        $orders = $this->createQueryBuilder('o')
            ->andWhere('o.user = :user')
            ->setParameter('user', $user->getId(), 'uuid')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return $orders;
    }

    /**
     * Lot de commandes jamais payées (pending_payment, cancelled) à purger, verrouillées en écriture :
     * à appeler dans une transaction.
     *
     * @return list<Order>
     */
    public function findUnpaidPurgeBatchForUpdate(\DateTimeImmutable $cutoff, int $limit): array
    {
        /** @var list<Order> $orders */
        $orders = $this->unpaidPurgeQuery($cutoff)
            ->orderBy('o.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();

        return $orders;
    }

    /**
     * Lot de commandes, tous statuts, dont les adresses sont à anonymiser.
     *
     * @return list<Order>
     */
    public function findAllPurgeBatch(\DateTimeImmutable $cutoff, int $limit): array
    {
        /** @var list<Order> $orders */
        $orders = $this->allPurgeQuery($cutoff)
            ->orderBy('o.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $orders;
    }

    public function countUnpaidPurgeEligible(\DateTimeImmutable $cutoff): int
    {
        return (int) $this->unpaidPurgeQuery($cutoff)
            ->select('COUNT(o.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countAllPurgeEligible(\DateTimeImmutable $cutoff): int
    {
        return (int) $this->allPurgeQuery($cutoff)
            ->select('COUNT(o.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Critère commun : adresses pas encore anonymisées et commande créée avant la date limite. */
    private function allPurgeQuery(\DateTimeImmutable $cutoff): QueryBuilder
    {
        return $this->createQueryBuilder('o')
            ->andWhere('o.addressesAnonymizedAt IS NULL')
            ->andWhere('o.createdAt < :cutoff')
            ->setParameter('cutoff', $cutoff, Types::DATETIME_IMMUTABLE);
    }

    private function unpaidPurgeQuery(\DateTimeImmutable $cutoff): QueryBuilder
    {
        return $this->allPurgeQuery($cutoff)
            ->andWhere('o.status IN (:unpaid)')
            ->setParameter('unpaid', [OrderStatus::PendingPayment, OrderStatus::Cancelled]);
    }

    public function countByStatus(OrderStatus $status): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.status = :status')
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
