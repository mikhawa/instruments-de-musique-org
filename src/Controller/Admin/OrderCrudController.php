<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\AdminOrderTransitioner;
use App\Admin\AdminTransitionResult;
use App\Controller\CsrfProtectedTrait;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Form\Admin\ShipmentData;
use App\Form\Admin\ShipmentFormType;
use App\Twig\MoneyExtension;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes en lecture seule ; seules écritures : expédition (formulaire de suivi) et annulation (POST + CSRF),
 * toutes deux par AdminOrderTransitioner (jamais pay, checkout ni refund).
 *
 * @extends AbstractCrudController<Order>
 */
#[AdminRoute(path: '/commandes', name: 'commandes')]
#[IsGranted('ROLE_ADMIN')]
final class OrderCrudController extends AbstractCrudController
{
    use CsrfProtectedTrait;

    public function __construct(
        private readonly AdminOrderTransitioner $transitioner,
        private readonly MoneyExtension $money,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Commande')
            ->setEntityLabelInPlural('Commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['reference', 'user.email', 'user.lastName'])
            ->overrideTemplate('crud/detail', 'admin/order/detail.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        $ship = Action::new('expedier', 'Expédier', 'fa fa-truck')
            ->linkToCrudAction('ship')
            ->addCssClass('btn-primary')
            ->displayIf(fn (Order $order): bool => $this->transitioner->canShip($order));

        $cancel = Action::new('annuler', 'Annuler la commande', 'fa fa-ban')
            ->linkToCrudAction('cancel')
            ->setTemplatePath('admin/action/post_csrf.html.twig')
            ->setHtmlAttributes([
                'data-csrf-prefix' => 'admin-commande-',
                'data-confirm' => 'Annuler cette commande ? Cette action est définitive.',
            ])
            ->displayIf(fn (Order $order): bool => $this->transitioner->canCancel($order));

        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_DETAIL, $ship)
            ->add(Crud::PAGE_DETAIL, $cancel);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $statuses = [];
        foreach (OrderStatus::cases() as $status) {
            if (OrderStatus::Cart !== $status) {
                $statuses[$status->label()] = $status->value;
            }
        }

        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices($statuses))
            ->add(DateTimeFilter::new('createdAt', 'Créée le'))
            ->add(DateTimeFilter::new('paidAt', 'Payée le'))
            ->add(DateTimeFilter::new('shippedAt', 'Expédiée le'))
            ->add(EntityFilter::new('user', 'Client'));
    }

    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        return parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters)
            ->andWhere('entity.status != :cartStatus')
            ->setParameter('cartStatus', OrderStatus::Cart);
    }

    public function configureFields(string $pageName): iterable
    {
        // Colonnes calculées : la propriété lue est ignorée, seul le formatage compte. Aucun champ en formulaire.
        yield TextField::new('reference', 'Référence');
        yield TextField::new('reference', 'Client')
            ->formatValue(static fn (mixed $value, Order $order): string => $order->getUser()?->getEmail() ?? '')
            ->hideOnForm();
        yield TextField::new('reference', 'Statut')
            ->formatValue(static fn (mixed $value, Order $order): string => $order->getStatus()->label())
            ->hideOnForm();
        yield TextField::new('reference', 'Total TTC')
            ->formatValue(fn (mixed $value, Order $order): string => $this->money->format($order->getTotalInclVatInCents()))
            ->hideOnForm();
        yield DateTimeField::new('createdAt', 'Créée le')->hideOnForm();
        yield DateTimeField::new('paidAt', 'Payée le')->hideOnForm();
        yield DateTimeField::new('shippedAt', 'Expédiée le')->hideOnForm();
        yield TextField::new('reference', 'Paiement')
            ->formatValue(static fn (mixed $value, Order $order): string => null === $order->getPaymentGateway()
                ? '—'
                : \sprintf('%s (%s)', $order->getPaymentGateway(), $order->getPaymentReference() ?? ''))
            ->onlyOnDetail();
        yield TextField::new('reference', 'Transporteur')
            ->formatValue(static fn (mixed $value, Order $order): string => $order->getCarrier()?->label() ?? '—')
            ->onlyOnDetail();
        yield TextField::new('reference', 'Numéro de suivi')
            ->formatValue(static fn (mixed $value, Order $order): string => $order->getTrackingNumber() ?? (null !== $order->getShippedAt() ? 'effacé (RGPD)' : '—'))
            ->onlyOnDetail();
        yield DateTimeField::new('addressesAnonymizedAt', 'Adresses anonymisées le')->onlyOnDetail();
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/expedier', name: 'expedier', options: ['methods' => ['GET', 'POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
    public function ship(AdminContext $context, Request $request): Response
    {
        $order = $context->getEntity()->getInstance();
        $admin = $this->getUser();
        if (!$order instanceof Order || !$admin instanceof User) {
            throw $this->createNotFoundException();
        }

        $id = $order->getId()->toRfc4122();
        $detailUrl = $this->generateUrl('admin_commandes_detail', ['entityId' => $id]);

        if (!$this->transitioner->canShip($order)) {
            $this->addFlash('warning', $this->refusalMessage($order));

            return new RedirectResponse($detailUrl, 303);
        }

        $data = new ShipmentData();
        $form = $this->createForm(ShipmentFormType::class, $data, ['csrf_token_id' => 'admin-expedition-'.$id]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $result = $this->transitioner->ship($order, $data->toDetails(), $admin);

            if (AdminTransitionResult::Applied === $result) {
                $this->addFlash('success', true === $order->getUser()?->isAnonymized()
                    ? \sprintf('Commande %s expédiée ; aucun email envoyé (compte anonymisé).', $order->getReference())
                    : \sprintf('Commande %s expédiée ; le client a été prévenu par email.', $order->getReference()));
            } else {
                $this->addFlash('warning', $this->refusalMessage($order));
            }

            return new RedirectResponse($detailUrl, 303);
        }

        return $this->render('admin/order/ship.html.twig', [
            'order' => $order,
            'form' => $form,
            'detailUrl' => $detailUrl,
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/annuler', name: 'annuler', options: ['methods' => ['POST'], 'requirements' => ['entityId' => Requirement::UUID_V7]])]
    public function cancel(AdminContext $context, Request $request): Response
    {
        $order = $context->getEntity()->getInstance();
        $admin = $this->getUser();
        if (!$order instanceof Order || !$admin instanceof User) {
            throw $this->createNotFoundException();
        }

        $id = $order->getId()->toRfc4122();
        $this->denyUnlessCsrfValid($request, 'admin-commande-annuler-'.$id);

        if (AdminTransitionResult::Applied === $this->transitioner->cancel($order, $admin)) {
            $this->addFlash('success', \sprintf('Commande %s annulée.', $order->getReference()));
        } else {
            $this->addFlash('warning', 'Annulation impossible : '.$this->refusalMessage($order, false));
        }

        return new RedirectResponse($this->generateUrl('admin_commandes_detail', ['entityId' => $id]), 303);
    }

    private function refusalMessage(Order $order, bool $shipping = true): string
    {
        $message = \sprintf('la commande est « %s ».', $order->getStatus()->label());
        if (!$shipping) {
            return $message;
        }

        return null !== $order->getAddressesAnonymizedAt()
            ? 'Expédition impossible : les adresses de la commande sont anonymisées.'
            : 'Expédition impossible : '.$message;
    }
}
