<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription (non `readonly` : hydraté par le composant Form).
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'Cette adresse e-mail est déjà utilisée.')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse e-mail.')]
    #[Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.')]
    #[Assert\Length(max: 180)]
    #[Assert\Regex(pattern: '/@anonyme\.invalid$/i', match: false, message: 'Ce domaine d\'adresse e-mail n\'est pas autorisé.')]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre prénom.')]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre nom.')]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
    #[Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans une fuite de données connue : choisissez-en un autre.', skipOnError: true)]
    public ?string $plainPassword = null;
}
