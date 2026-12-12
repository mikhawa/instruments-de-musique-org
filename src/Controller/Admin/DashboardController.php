<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Enum\OrderStatus;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem as AdminMenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'pendingPaymentCount' => $this->orders->countByStatus(OrderStatus::PendingPayment),
            'toShipCount' => $this->orders->countByStatus(OrderStatus::Paid),
            'outOfStockCount' => $this->products->countPublishedOutOfStock(),
            'outOfStockUrl' => $this->adminUrlGenerator
                ->setController(ProductCrudController::class)
                ->setAction(Action::INDEX)
                ->set('filters', ['isPublished' => '1', 'stock' => ['comparison' => '=', 'value' => '0']])
                ->generateUrl(),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Instruments de musique — administration')
            ->setLocales(['fr']);
    }

    public function configureAssets(): Assets
    {
        return parent::configureAssets()->addAssetMapperEntry('admin');
    }

    public function configureMenuItems(): iterable
    {
        yield AdminMenuItem::linkToDashboard('Tableau de bord', 'fa fa-home');

        yield AdminMenuItem::section('Contenu');
        yield AdminMenuItem::linkTo(InstrumentFamilyCrudController::class, 'Familles', 'fa fa-layer-group');
        yield AdminMenuItem::linkTo(InstrumentCrudController::class, 'Instruments', 'fa fa-guitar');
        yield AdminMenuItem::linkTo(MenuCrudController::class, 'Menus', 'fa fa-bars');
        yield AdminMenuItem::linkTo(MenuItemCrudController::class, 'Entrées de menu', 'fa fa-list');

        yield AdminMenuItem::section('Boutique');
        yield AdminMenuItem::linkTo(ProductCrudController::class, 'Produits', 'fa fa-box');
        yield AdminMenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fa fa-receipt');

        yield AdminMenuItem::section('Livraison');
        yield AdminMenuItem::linkTo(ShippingZoneCrudController::class, 'Zones et tarifs', 'fa fa-truck');
        yield AdminMenuItem::linkTo(ShippingZoneCountryCrudController::class, 'Pays livrés', 'fa fa-flag');

        yield AdminMenuItem::section('Clients');
        yield AdminMenuItem::linkTo(UserCrudController::class, 'Clients', 'fa fa-users');

        yield AdminMenuItem::section();
        yield AdminMenuItem::linkToRoute('Retour au site', 'fa fa-arrow-left', 'app_home');
    }
}
