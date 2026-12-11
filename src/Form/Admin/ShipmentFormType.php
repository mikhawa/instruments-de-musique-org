<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Shipping\Carrier;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire d'expédition ; le jeton CSRF est propre à la commande (option `csrf_token_id`).
 *
 * @extends AbstractType<ShipmentData>
 */
final class ShipmentFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('carrier', EnumType::class, [
                'class' => Carrier::class,
                'label' => 'Transporteur',
                'placeholder' => 'Choisir…',
                'choice_label' => static fn (Carrier $carrier): string => $carrier->label(),
            ])
            ->add('trackingNumber', TextType::class, [
                'label' => 'Numéro de suivi',
                'attr' => ['maxlength' => 64, 'autocomplete' => 'off'],
                'help' => 'Lettres, chiffres et tirets (4 à 40 caractères) ; les espaces sont ignorés.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ShipmentData::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
        ]);
        $resolver->setRequired('csrf_token_id');
        $resolver->setAllowedTypes('csrf_token_id', 'string');
    }
}
