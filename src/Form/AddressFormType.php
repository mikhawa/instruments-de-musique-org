<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\AddressData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<AddressData>
 */
final class AddressFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, ['label' => 'Libellé (ex. : Domicile)', 'required' => false])
            ->add('firstName', TextType::class, ['label' => 'Prénom'])
            ->add('lastName', TextType::class, ['label' => 'Nom'])
            ->add('company', TextType::class, ['label' => 'Société', 'required' => false])
            ->add('line1', TextType::class, ['label' => 'Adresse'])
            ->add('line2', TextType::class, ['label' => 'Complément d\'adresse', 'required' => false])
            ->add('postalCode', TextType::class, ['label' => 'Code postal'])
            ->add('city', TextType::class, ['label' => 'Ville'])
            ->add('countryCode', CountryType::class, [
                'label' => 'Pays',
                'preferred_choices' => ['BE', 'FR', 'LU', 'NL', 'DE'],
                'placeholder' => 'Choisir un pays',
            ])
            ->add('phone', TelType::class, ['label' => 'Téléphone', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => AddressData::class]);
    }
}
