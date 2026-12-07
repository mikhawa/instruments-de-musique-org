<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Menu;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @extends AbstractCrudController<Menu>
 */
#[AdminRoute(path: '/menus', name: 'menus')]
#[IsGranted('ROLE_ADMIN')]
final class MenuCrudController extends AbstractCrudController
{
    public function __construct(private readonly AdminUrlGeneratorInterface $adminUrlGenerator)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Menu::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Menu')
            ->setEntityLabelInPlural('Menus')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'slug']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $voirEntrees = Action::new('voirEntrees', 'Voir les entrées')
            ->linkToUrl(fn (Menu $menu): string => $this->adminUrlGenerator
                ->unsetAll()
                ->setController(MenuItemCrudController::class)
                ->setAction(Action::INDEX)
                ->set('filters', ['menu' => ['comparison' => '=', 'value' => $menu->getSlug()]])
                ->generateUrl());

        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL)
            ->add(Crud::PAGE_DETAIL, $voirEntrees)
            ->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->askConfirmation('Les entrées de ce menu seront supprimées.'))
            ->update(Crud::PAGE_DETAIL, Action::DELETE, static fn (Action $action): Action => $action->askConfirmation('Les entrées de ce menu seront supprimées.'));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('isPublished', 'Publié'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield SlugField::new('slug', 'Slug')
            ->setTargetFieldName('name')
            ->setHelp('Identifiant d\'URL définitif')
            ->onlyWhenCreating();
        yield TextField::new('slug', 'Slug')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield AssociationField::new('family', 'Famille (facultatif)')->autocomplete();
        yield IntegerField::new('position', 'Position');
        yield BooleanField::new('isPublished', 'Publié');
        yield IntegerField::new('items.count', 'Entrées')
            ->setVirtual(true)
            ->formatValue(static fn ($value, Menu $menu): int => $menu->getItems()->count())
            ->onlyOnDetail();
    }
}
