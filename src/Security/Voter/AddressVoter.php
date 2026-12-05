<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Address;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Une adresse n'est gérable que par son propriétaire (y compris pour un administrateur).
 * Les contrôleurs convertissent le refus en 404 pour ne pas révéler l'existence de l'adresse.
 *
 * @extends Voter<string, Address>
 */
final class AddressVoter extends Voter
{
    public const string MANAGE = 'ADDRESS_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Address;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User
            && $subject->getUser()->getId()->equals($user->getId());
    }
}
