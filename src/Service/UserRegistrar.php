<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte client à partir des données validées de l'inscription.
 * Le rôle est toujours ROLE_USER : l'utilisateur ne choisit jamais ses rôles.
 */
final class UserRegistrar
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function register(RegistrationData $data): User
    {
        $user = (new User())
            ->setEmail((string) $data->email)
            ->setFirstName((string) $data->firstName)
            ->setLastName((string) $data->lastName)
            ->setRoles(['ROLE_USER']);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
