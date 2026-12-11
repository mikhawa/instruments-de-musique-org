<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Form\Admin\ShippingRateFormType;
use App\Twig\MoneyExtension;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<ShippingZone>
 */
#[AdminRoute(path: '/zones-de-livraison', name: 'zones_livraison')]
#[IsGranted('ROLE_ADMIN')]
final class ShippingZoneCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly MoneyExtension $money,
        private readonly AdminUrlGeneratorInterface $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return ShippingZone::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Zone de livraison')
            ->setEntityLabelInPlural('Zones de livraison')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $countries = Action::new('countries', 'Pays', 'fa fa-flag')
            ->linkToUrl(fn (ShippingZone $zone): string => $this->countriesUrl($zone));

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_INDEX, $countries)
            ->add(Crud::PAGE_DETAIL, $countries);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('name', 'Nom');
        yield IntegerField::new('position', 'Position');
        // Colonnes calculées : la propriété lue (nom) est ignorée, seul le formatage compte.
        yield TextField::new('name', 'Pays')
            ->formatValue(static fn (mixed $value, ShippingZone $zone): string => (string) $zone->getCountries()->count())
            ->hideOnForm();
        yield TextField::new('name', 'Tarifs')
            ->formatValue(fn (mixed $value, ShippingZone $zone): string => $this->describeRates($zone))
            ->hideOnForm();
        yield CollectionField::new('rates', 'Tarifs')
            ->setEntryType(ShippingRateFormType::class)
            ->allowAdd()
            ->allowDelete()
            ->setEntryIsComplex()
            ->setFormTypeOption('by_reference', false)
            ->setHelp('Un tarif au seuil 0 est obligatoire. Les commandes existantes ne changent pas. Un client en cours de commande verra le nouveau port et devra confirmer à nouveau. Pour échanger deux seuils, faites-le en deux enregistrements.')
            ->onlyOnForms();
    }

    private function describeRates(ShippingZone $zone): string
    {
        $rates = $zone->getRates()->toArray();
        usort($rates, static fn (ShippingRate $a, ShippingRate $b): int => $a->getMinItemsTotalExclVatInCents() <=> $b->getMinItemsTotalExclVatInCents());

        $parts = array_map(
            fn (ShippingRate $rate): string => \sprintf(
                'dès %s HT : %s HT',
                $this->money->format($rate->getMinItemsTotalExclVatInCents()),
                $this->money->format($rate->getPriceExclVatInCents()),
            ),
            $rates,
        );

        return implode(' ; ', $parts);
    }

    private function countriesUrl(ShippingZone $zone): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setController(ShippingZoneCountryCrudController::class)
            ->setAction(Action::INDEX)
            ->set('filters', ['zone' => ['comparison' => '=', 'value' => $zone->getId()]])
            ->generateUrl();
    }
}
