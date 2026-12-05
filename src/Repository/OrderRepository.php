<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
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
}
