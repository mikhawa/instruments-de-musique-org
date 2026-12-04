<?php

declare(strict_types=1);

namespace App\Order;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Génère le numéro de commande « CMD-AAAA-NNNNNN » (compteur annuel sans doublon ni trou).
 * Doit s'exécuter dans la transaction de la transition ET du flush : un rollback annule aussi l'incrément.
 */
final class OrderReferenceGenerator
{
    private const TIMEZONE = 'Europe/Brussels';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param \DateTimeImmutable|null $at date de la transition (défaut : maintenant, via l'horloge)
     *
     * @throws \LogicException hors transaction
     */
    public function next(?\DateTimeImmutable $at = null): string
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException('OrderReferenceGenerator exige une transaction active (verrou de ligne jusqu\'au commit).');
        }

        $year = (int) ($at ?? $this->clock->now())
            ->setTimezone(new \DateTimeZone(self::TIMEZONE))
            ->format('Y');

        // 1. La ligne de l'année existe (sans erreur si deux transactions la créent en même temps).
        $connection->executeStatement(
            'INSERT INTO order_sequence (year, last_number) VALUES (:year, 0) ON DUPLICATE KEY UPDATE last_number = last_number',
            ['year' => $year],
        );
        // 2. Verrou exclusif de la ligne jusqu'au COMMIT / ROLLBACK.
        $last = (int) $connection->fetchOne(
            'SELECT last_number FROM order_sequence WHERE year = :year FOR UPDATE',
            ['year' => $year],
        );
        // 3. Incrément.
        $next = $last + 1;
        $connection->executeStatement(
            'UPDATE order_sequence SET last_number = :next WHERE year = :year',
            ['next' => $next, 'year' => $year],
        );

        return \sprintf('CMD-%04d-%06d', $year, $next);
    }
}
