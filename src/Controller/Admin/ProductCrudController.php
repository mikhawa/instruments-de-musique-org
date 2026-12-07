<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Form\Type\EuroCentsType;
use App\Twig\MoneyExtension;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * @extends AbstractCrudController<Product>
 */
#[AdminRoute(path: '/produits', name: 'produits')]
#[IsGranted('ROLE_ADMIN')]
final class ProductCrudController extends AbstractCrudController
{
    public function __construct(private readonly MoneyExtension $money)
    {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Produit')
            ->setEntityLabelInPlural('Produits')
            ->setDefaultSort(['name' => 'ASC'])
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
        return $filters
            ->add(BooleanFilter::new('isPublished', 'Publié'))
            ->add(EntityFilter::new('instrument', 'Instrument'))
            ->add(NumericFilter::new('stock', 'Stock'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield SlugField::new('slug', 'Slug')
            ->setTargetFieldName('name')
            ->setHelp('Identifiant d\'URL définitif')
            ->onlyWhenCreating();
        yield TextField::new('slug', 'Slug')->hideOnForm();
        yield TextField::new('name', 'Nom');
        yield AssociationField::new('instrument', 'Instrument')
            ->autocomplete()
            ->setRequired(false);
        yield TextEditorField::new('description', 'Description')
            ->setTemplatePath('admin/field/texte_riche.html.twig')
            ->hideOnIndex();

        yield Field::new('priceExclVatInCents', 'Prix HT (€)')
            ->setFormType(EuroCentsType::class)
            ->setHelp('Modifier un prix ne change pas les commandes existantes.')
            ->onlyOnForms();
        yield Field::new('priceExclVatInCents', 'Prix HT')
            ->formatValue(fn (mixed $value): string => $this->money->format(\is_int($value) ? $value : null))
            ->hideOnForm();
        yield Field::new('priceInclVatInCents', 'Prix TTC')
            ->formatValue(fn (mixed $value): string => $this->money->format(\is_int($value) ? $value : null))
            ->hideOnForm();
        yield ChoiceField::new('vatRateBasisPoints', 'TVA')
            ->setChoices(['0 %' => 0, '6 %' => 600, '12 %' => 1200, '21 %' => 2100]);

        yield IntegerField::new('stock', 'Stock initial')
            ->setHelp('Saisi à la création ; ensuite, utiliser l\'ajustement du stock.')
            ->onlyWhenCreating();
        yield IntegerField::new('stock', 'Stock')->hideOnForm();

        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('uploads/products')
            ->hideOnForm();
        yield TextField::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions(['allow_delete' => true, 'download_uri' => false])
            ->onlyOnForms();
        yield BooleanField::new('isPublished', 'Publié');
        yield DateTimeField::new('createdAt', 'Créé le')->onlyOnDetail();
        yield DateTimeField::new('updatedAt', 'Modifié le')->onlyOnDetail();
    }
}
