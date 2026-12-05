<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Accès aux commandes : lecture par le propriétaire ou un administrateur, annulation et paiement par le propriétaire seulement
 * (l'annulation par un administrateur passera par EasyAdmin). Le statut n'est pas examiné ici : la possibilité de
 * la transition est vérifiée sous verrou par CustomerOrderCanceller.
 * Les contrôleurs convertissent le refus en 404 pour ne pas révéler l'existence de la commande.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const string VIEW = 'ORDER_VIEW';
    public const string CANCEL = 'ORDER_CANCEL';
    public const string PAY = 'ORDER_PAY';

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::CANCEL, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $isOwner = $subject->getUser()?->getId()->equals($user->getId()) ?? false;

        return match ($attribute) {
            self::VIEW => $isOwner || $this->accessDecisionManager->decide($token, ['ROLE_ADMIN']),
            self::CANCEL, self::PAY => $isOwner,
            default => false,
        };
    }
}
