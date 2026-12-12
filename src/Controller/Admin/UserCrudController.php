<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Filter\AdministratorFilter;
use App\Controller\CsrfProtectedTrait;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Gdpr\AccountAnonymizer;
use App\Security\AdminRoleChangeResult;
use App\Security\AdminRoleManager;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Clients en lecture seule (jamais le mot de passe) ; seules écritures : rôle administrateur et anonymisation,
 * en POST + CSRF, conditions revérifiées côté serveur.
 *
 * @extends AbstractCrudController<User>
 */
#[AdminRoute(path: '/utilisateurs', name: 'utilisateurs')]
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    use CsrfProtectedTrait;

    private const TOKEN_PREFIX = 'admin-utilisateur-';

    public function __construct(
        private readonly AdminRoleManager $roleManager,
        private readonly AccountAnonymizer $anonymizer,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Client')
            ->setEntityLabelInPlural('Clients')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $grant = $this->postAction('promouvoir', 'Promouvoir administrateur', 'fa fa-user-shield', 'Promouvoir ce compte administrateur ?')
            ->displayIf(static fn (User $user): bool => !$user->isAnonymized() && !self::isAdmin($user));

        $revoke = $this->postAction('retirer', 'Retirer le rôle administrateur', 'fa fa-user-minus', 'Retirer le rôle administrateur à ce compte ?')
            ->displayIf(fn (User $user): bool => self::isAdmin($user) && !$this->isCurrentUser($user));

        $anonymize = $this->postAction('anonymiser', 'Anonymiser le compte', 'fa fa-user-slash', 'Anonymisation irréversible ; les commandes non payées seront annulées. Continuer ?')
            ->displayIf(fn (User $user): bool => !$user->isAnonymized() && !self::isAdmin($user) && !$this->isCurrentUser($user));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_DETAIL, $grant)
            ->add(Crud::PAGE_DETAIL, $revoke)
            ->add(Crud::PAGE_DETAIL, $anonymize);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(AdministratorFilter::new('roles', 'Profil'))
            ->add(NullFilter::new('anonymizedAt', 'Anonymisation')->setChoiceLabels('Non anonymisés', 'Anonymisés'));
    }

    public function configureFields(string $pageName): iterable
    {
        // Lecture seule : aucun champ en formulaire, jamais `password`.
        yield TextField::new('email', 'Email')->hideOnForm();
        yield TextField::new('firstName', 'Prénom')->hideOnForm();
        yield TextField::new('lastName', 'Nom')->hideOnForm();
        yield TextField::new('email', 'Profil')
            ->formatValue(static fn (mixed $value, User $user): string => self::isAdmin($user) ? 'Administrateur' : 'Client')
            ->hideOnForm();
        yield DateTimeField::new('createdAt', 'Inscrit le')->hideOnForm();
        yield DateTimeField::new('anonymizedAt', 'Anonymisé le')->hideOnForm();
        yield TextField::new('email', 'Commandes')
            ->formatValue(function (mixed $value, User $user): string {
                $count = $user->getOrders()->filter(static fn ($order): bool => OrderStatus::Cart !== $order->getStatus())->count();
                if (0 === $count) {
                    return '0';
                }
                $url = $this->generateUrl('admin_commandes_index', ['filters' => ['user' => ['comparison' => '=', 'value' => $user->getId()->toRfc4122()]]]);

                return \sprintf('<a href="%s">%d</a>', htmlspecialchars($url, \ENT_QUOTES), $count);
            })
            ->renderAsHtml()
            ->hideOnForm();
    }

    /**
     * @param AdminContext<User> $context
     */
    #[AdminRoute(path: '/{entityId}/promouvoir', name: 'promouvoir', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
    public function grant(AdminContext $context, Request $request): Response
    {
        $target = $this->target($context, $request, 'promouvoir');

        [$type, $message] = match ($this->roleManager->grant($target, $this->currentAdmin())) {
            AdminRoleChangeResult::Granted => ['success', 'Le compte est désormais administrateur.'],
            AdminRoleChangeResult::AlreadyAdmin => ['warning', 'Ce compte est déjà administrateur.'],
            AdminRoleChangeResult::Anonymized => ['warning', 'Un compte anonymisé ne peut pas devenir administrateur.'],
            default => ['warning', 'Promotion impossible.'],
        };
        $this->addFlash($type, $message);

        return $this->backToDetail($target);
    }

    /**
     * @param AdminContext<User> $context
     */
    #[AdminRoute(path: '/{entityId}/retirer', name: 'retirer', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
    public function revoke(AdminContext $context, Request $request): Response
    {
        $target = $this->target($context, $request, 'retirer');

        [$type, $message] = match ($this->roleManager->revoke($target, $this->currentAdmin())) {
            AdminRoleChangeResult::Revoked => ['success', 'Le rôle administrateur a été retiré.'],
            AdminRoleChangeResult::SelfRevocation => ['warning', 'Vous ne pouvez pas retirer votre propre rôle administrateur.'],
            AdminRoleChangeResult::LastAdmin => ['warning', 'Impossible : ce compte est le dernier administrateur.'],
            AdminRoleChangeResult::NotAdmin => ['warning', 'Ce compte n\'est pas administrateur.'],
            default => ['warning', 'Retrait impossible.'],
        };
        $this->addFlash($type, $message);

        return $this->backToDetail($target);
    }

    /**
     * @param AdminContext<User> $context
     */
    #[AdminRoute(path: '/{entityId}/anonymiser', name: 'anonymiser', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
    public function anonymize(AdminContext $context, Request $request): Response
    {
        $target = $this->target($context, $request, 'anonymiser');

        if ($target->isAnonymized()) {
            $this->addFlash('warning', 'Ce compte est déjà anonymisé.');
        } elseif (self::isAdmin($target)) {
            $this->addFlash('warning', 'Anonymisation refusée : retirez d\'abord le rôle administrateur.');
        } elseif ($this->isCurrentUser($target)) {
            $this->addFlash('warning', 'Anonymisation refusée : vous ne pouvez pas anonymiser votre propre compte ici.');
        } else {
            $this->anonymizer->anonymize($target, $this->currentAdmin());
            $this->addFlash('success', 'Compte anonymisé ; les commandes non payées ont été annulées.');
        }

        return $this->backToDetail($target);
    }

    private function postAction(string $name, string $label, string $icon, string $confirmation): Action
    {
        return Action::new($name, $label, $icon)
            ->linkToCrudAction(match ($name) {
                'promouvoir' => 'grant',
                'retirer' => 'revoke',
                default => 'anonymize',
            })
            ->setTemplatePath('admin/action/post_csrf.html.twig')
            ->setHtmlAttributes([
                'data-csrf-prefix' => self::TOKEN_PREFIX,
                'data-confirm' => $confirmation,
            ]);
    }

    /**
     * @param AdminContext<User> $context
     */
    private function target(AdminContext $context, Request $request, string $action): User
    {
        $target = $context->getEntity()->getInstance();
        if (!$target instanceof User) {
            throw $this->createNotFoundException();
        }
        $this->denyUnlessCsrfValid($request, self::TOKEN_PREFIX.$action.'-'.$target->getId()->toRfc4122());

        return $target;
    }

    private function backToDetail(User $target): RedirectResponse
    {
        return new RedirectResponse($this->generateUrl('admin_utilisateurs_detail', ['entityId' => $target->getId()->toRfc4122()]), 303);
    }

    private static function isAdmin(User $user): bool
    {
        return \in_array('ROLE_ADMIN', $user->getRoles(), true);
    }

    private function currentAdmin(): ?User
    {
        $current = $this->getUser();

        return $current instanceof User ? $current : null;
    }

    private function isCurrentUser(User $user): bool
    {
        $current = $this->getUser();

        return $current instanceof User && $current->getId()->equals($user->getId());
    }
}
