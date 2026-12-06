<?php

declare(strict_types=1);

namespace App\EventSubscriber\Admin;

use App\Admin\DeletionGuard;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Event\BeforeEntityDeletedEvent;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Empêche la suppression (aucune écriture) quand des éléments liés la rendraient incohérente.
 */
final class DeletionGuardSubscriber
{
    public function __construct(
        private readonly DeletionGuard $guard,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
        private readonly RequestStack $requestStack,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param BeforeEntityDeletedEvent<object> $event
     */
    #[AsEventListener(event: BeforeEntityDeletedEvent::class)]
    public function onBeforeEntityDeleted(BeforeEntityDeletedEvent $event): void
    {
        $entity = $event->getEntityInstance();
        $blockers = $this->guard->blockersFor($entity);
        if ([] === $blockers) {
            return;
        }

        $session = $this->requestStack->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            foreach ($blockers as $message) {
                $session->getFlashBag()->add('danger', $message);
            }
        }

        $identifiers = $this->entityManager->getClassMetadata($entity::class)->getIdentifierValues($entity);
        $id = [] === $identifiers ? null : (string) reset($identifiers);

        $url = $this->adminUrlGenerator
            ->unset('referrer')
            ->setAction(Action::DETAIL)
            ->setEntityId($id)
            ->generateUrl();

        $event->setResponse(new RedirectResponse($url, 303));
    }
}
