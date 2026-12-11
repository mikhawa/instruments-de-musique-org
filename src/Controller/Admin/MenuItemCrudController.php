<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<MenuItem>
 */
#[AdminRoute(path: '/entrees-de-menu', name: 'entrees_menu')]
#[IsGranted('ROLE_ADMIN')]
final class MenuItemCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return MenuItem::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Entrée de menu')
            ->setEntityLabelInPlural('Entrées de menu')
            ->setDefaultSort(['menu' => 'ASC', 'position' => 'ASC'])
            ->setSearchFields(['label', 'url']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('menu', 'Menu'))
            ->add(BooleanFilter::new('isPublished', 'Publiée'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('menu', 'Menu')->autocomplete();
        yield TextField::new('label', 'Libellé');
        yield TextField::new('targetType', 'Cible')
            ->formatValue(static fn ($value, MenuItem $item): string => match ($value) {
                'family' => 'Famille : '.$item->getTargetFamily()?->getName(),
                'instrument' => 'Instrument : '.$item->getTargetInstrument()?->getName(),
                'url' => 'URL : '.$item->getUrl(),
                default => '—',
            })
            ->onlyOnIndex();
        yield AssociationField::new('targetFamily', 'Famille cible')
            ->autocomplete()
            ->setRequired(false)
            ->setHelp('Renseignez exactement une cible : une famille, un instrument ou une URL (chemin interne « /… » ou adresse http(s)).')
            ->hideOnIndex();
        yield AssociationField::new('targetInstrument', 'Instrument cible')
            ->autocomplete()
            ->setRequired(false)
            ->hideOnIndex();
        yield TextField::new('url', 'URL')
            ->setRequired(false)
            ->hideOnIndex();
        yield IntegerField::new('position', 'Position');
        yield BooleanField::new('isPublished', 'Publiée');
    }
}
