<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\ShippingRate;
use App\Form\Type\EuroCentsType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Une ligne de la grille de port d'une zone : seuil de total HT et prix de port HT (saisis en euros, stockés en centimes).
 *
 * @extends AbstractType<ShippingRate>
 */
final class ShippingRateFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('minItemsTotalExclVatInCents', EuroCentsType::class, [
                'label' => 'À partir de (HT, €)',
                'required' => true,
                'help' => 'Total HT des lignes du panier à partir duquel ce tarif s\'applique (0 pour le tarif de base).',
            ])
            ->add('priceExclVatInCents', EuroCentsType::class, [
                'label' => 'Port HT (€), 0 = offert',
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ShippingRate::class]);
    }
}
