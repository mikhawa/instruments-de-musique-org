<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\InstrumentFamily;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * @extends AbstractCrudController<InstrumentFamily>
 */
#[AdminRoute(path: '/familles', name: 'familles')]
#[IsGranted('ROLE_ADMIN')]
final class InstrumentFamilyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return InstrumentFamily::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Famille')
            ->setEntityLabelInPlural('Familles')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'slug'])
            ->addFormTheme('@VichUploader/Form/fields.html.twig');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(BooleanFilter::new('isPublished', 'Publiée'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield SlugField::new('slug', 'Slug')
            ->setTargetFieldName('name')
            ->setHelp('Identifiant d\'URL définitif')
            ->onlyWhenCreating();
        yield TextField::new('slug', 'Slug')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield TextEditorField::new('presentation', 'Présentation')
            ->setTemplatePath('admin/field/texte_riche.html.twig')
            ->hideOnIndex();
        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('uploads/families')
            ->hideOnForm();
        yield TextField::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions(['allow_delete' => true, 'download_uri' => false])
            ->onlyOnForms();
        yield IntegerField::new('position', 'Position');
        yield BooleanField::new('isPublished', 'Publiée');
        yield DateTimeField::new('createdAt', 'Créée le')->onlyOnDetail();
        yield DateTimeField::new('updatedAt', 'Modifiée le')->onlyOnDetail();
    }
}
