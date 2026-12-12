<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Attribution et retrait du rôle administrateur (ADR 0005) : jamais sur soi-même, jamais jusqu'à zéro administrateur.
 */
final class AdminRoleManager
{
    private const ROLE = 'ROLE_ADMIN';

    public function __construct(
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'monolog.logger.admin')] private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param User|null $actor null = console
     */
    public function grant(User $target, ?User $actor): AdminRoleChangeResult
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($target): AdminRoleChangeResult {
            // Verrou sur la même ligne que la révocation : sérialise les changements de rôles.
            $this->users->lockActiveAdmins();
            $this->entityManager->refresh($target);

            if ($target->isAnonymized()) {
                return AdminRoleChangeResult::Anonymized;
            }
            if (\in_array(self::ROLE, $target->getRoles(), true)) {
                return AdminRoleChangeResult::AlreadyAdmin;
            }

            $target->setRoles([...$this->storedRoles($target), self::ROLE]);

            return AdminRoleChangeResult::Granted;
        });

        if (AdminRoleChangeResult::Granted === $result) {
            $this->logger->info('Rôle administrateur attribué.', [
                'user' => $target->getId()->toRfc4122(),
                'actor' => $actor?->getId()->toRfc4122() ?? 'console',
            ]);
        }

        return $result;
    }

    /**
     * @param User|null $actor null = console
     */
    public function revoke(User $target, ?User $actor): AdminRoleChangeResult
    {
        $result = $this->entityManager->wrapInTransaction(function () use ($target, $actor): AdminRoleChangeResult {
            if (null !== $actor && $actor->getId()->equals($target->getId())) {
                return AdminRoleChangeResult::SelfRevocation;
            }

            $admins = $this->users->lockActiveAdmins();
            $ids = array_map(static fn (User $u): string => $u->getId()->toRfc4122(), $admins);
            if (!\in_array($target->getId()->toRfc4122(), $ids, true)) {
                return AdminRoleChangeResult::NotAdmin;
            }
            if (1 === \count($admins)) {
                return AdminRoleChangeResult::LastAdmin;
            }

            $target->setRoles($this->storedRoles($target));

            return AdminRoleChangeResult::Revoked;
        });

        if (AdminRoleChangeResult::Revoked === $result) {
            $this->logger->info('Rôle administrateur retiré.', [
                'user' => $target->getId()->toRfc4122(),
                'actor' => $actor?->getId()->toRfc4122() ?? 'console',
            ]);
        }

        return $result;
    }

    /**
     * Rôles stockés sans ROLE_ADMIN ni ROLE_USER (implicite).
     *
     * @return list<string>
     */
    private function storedRoles(User $user): array
    {
        return array_values(array_filter(
            $user->getRoles(),
            static fn (string $role): bool => self::ROLE !== $role && 'ROLE_USER' !== $role,
        ));
    }
}
