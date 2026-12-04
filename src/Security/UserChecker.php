<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse la connexion d'un compte anonymisé (RGPD).
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->isAnonymized()) {
            // Message volontairement neutre : identique à celui d'identifiants invalides.
            throw new CustomUserMessageAccountStatusException('Identifiants invalides.');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
