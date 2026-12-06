<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Met à jour automatiquement le hash du mot de passe lorsque l'algorithme évolue.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances de "%s" attendues, "%s" reçu.', User::class, $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    /**
     * Administrateurs actifs (non anonymisés), verrouillés en écriture (`FOR UPDATE`, triés par id) : à appeler dans une transaction.
     *
     * @return list<User>
     *
     * @throws \LogicException hors transaction
     */
    public function lockActiveAdmins(): array
    {
        $em = $this->getEntityManager();
        if (!$em->getConnection()->isTransactionActive()) {
            throw new \LogicException('Le verrouillage des administrateurs exige une transaction active.');
        }

        $rsm = new ResultSetMappingBuilder($em);
        $rsm->addRootEntityFromClassMetadata(User::class, 'u');
        $sql = 'SELECT '.$rsm->generateSelectClause(['u' => 'u']).' FROM user u'
            .' WHERE u.anonymized_at IS NULL AND u.roles LIKE \'%"ROLE_ADMIN"%\' ORDER BY u.id FOR UPDATE';

        /** @var list<User> $admins */
        $admins = $em->createNativeQuery($sql, $rsm)->getResult();

        return $admins;
    }
}
