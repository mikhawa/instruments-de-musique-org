<?php

declare(strict_types=1);

namespace App\Gdpr;

use App\Entity\User;
use App\Enum\OrderStatus;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Anonymisation d'un compte (RGPD) : la ligne `user` est conservée (commandes payées), jamais supprimée.
 */
final class AccountAnonymizer
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly OrderRepository $orders,
        private readonly OrderWorkflow $workflow,
        private readonly ClockInterface $clock,
        #[Autowire(service: 'monolog.logger.admin')]
        private readonly LoggerInterface $adminLogger,
    ) {
    }

    /**
     * @param User|null $actor administrateur à l'origine de l'anonymisation (journalisée sur le canal « admin ») ; null = demande du titulaire
     *
     * @throws \LogicException si le compte est déjà anonymisé
     */
    public function anonymize(User $user, ?User $actor = null): void
    {
        if ($user->isAnonymized()) {
            throw new \LogicException('Ce compte est déjà anonymisé.');
        }

        $this->entityManager->wrapInTransaction(function () use ($user): void {
            $now = $this->clock->now();

            // Verrou de ligne : un paiement concurrent (étape 10) est sérialisé avec l'anonymisation.
            foreach ($this->orders->findByUserForUpdate($user) as $order) {
                if ($this->workflow->can($order, OrderTransition::Cancel)) {
                    $this->workflow->apply($order, OrderTransition::Cancel);
                    $order->anonymizeAddresses($now);
                } elseif (OrderStatus::Cancelled === $order->getStatus()) {
                    $order->anonymizeAddresses($now);
                }
                // paid, shipped, refunded : conservées telles quelles (obligation légale).
            }

            $user->anonymize(
                sprintf('anonyme-%s@anonyme.invalid', bin2hex($user->getId()->toBinary())),
                '!'.bin2hex(random_bytes(32)),
                $now,
            );
        });

        if (null !== $actor) {
            $this->adminLogger->info('Compte anonymisé par l\'administration.', [
                'user' => $user->getId()->toRfc4122(),
                'actor' => $actor->getId()->toRfc4122(),
            ]);
        }
    }
}
