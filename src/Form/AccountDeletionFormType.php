<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Confirmation de suppression de compte : ressaisie du mot de passe et case à cocher.
 * Le jeton CSRF est géré par le contrôleur (denyUnlessCsrfValid, vraie 403), pas par le formulaire.
 *
 * @extends AbstractType<null>
 */
final class AccountDeletionFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'mapped' => false,
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new NotBlank(message: 'Saisissez votre mot de passe.'),
                    new UserPassword(message: 'Mot de passe incorrect.'),
                ],
            ])
            ->add('confirm', CheckboxType::class, [
                'label' => 'Je comprends que cette suppression est définitive',
                'mapped' => false,
                'constraints' => [new IsTrue(message: 'Cochez la case pour confirmer.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['csrf_protection' => false]);
    }
}
