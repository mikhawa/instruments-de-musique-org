<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire d'ajustement du stock ; le jeton CSRF est propre au produit (option `csrf_token_id`).
 *
 * @extends AbstractType<StockAdjustmentData>
 */
final class StockAdjustmentFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('expectedStock', HiddenType::class)
            ->add('newStock', IntegerType::class, [
                'label' => 'Nouveau stock',
                'attr' => ['min' => 0, 'max' => 1000000],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => StockAdjustmentData::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
        ]);
        $resolver->setRequired('csrf_token_id');
        $resolver->setAllowedTypes('csrf_token_id', 'string');
    }
}
