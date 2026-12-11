<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ShippingZoneCountry;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CountryField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<ShippingZoneCountry>
 */
#[AdminRoute(path: '/pays-livres', name: 'pays_livres')]
#[IsGranted('ROLE_ADMIN')]
final class ShippingZoneCountryCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return ShippingZoneCountry::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Pays livré')
            ->setEntityLabelInPlural('Pays livrés')
            ->setDefaultSort(['zone' => 'ASC', 'countryCode' => 'ASC'])
            ->setSearchFields(['countryCode']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $confirmation = 'Ce pays ne sera plus livrable : les clients qui y résident ne pourront plus commander.';

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->askConfirmation($confirmation))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->askConfirmation($confirmation));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(EntityFilter::new('zone', 'Zone'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield CountryField::new('countryCode', 'Pays')
            ->setHelp('Choisi à la création ; pour changer de pays, supprimez cette ligne et recréez-la.')
            ->onlyWhenCreating();
        yield CountryField::new('countryCode', 'Pays')->hideOnForm();
        yield TextField::new('countryCode', 'Code')->hideOnForm();
        yield AssociationField::new('zone', 'Zone')
            ->setRequired(true)
            ->setHelp('Changer la zone déplace le pays vers un autre tarif de port.');
    }
}
