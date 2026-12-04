<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use App\Exception\EmailDejaUtiliseException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte client à partir des données validées de l'inscription.
 * Le rôle est toujours ROLE_USER : l'utilisateur ne choisit jamais ses rôles.
 *
 * @throws EmailDejaUtiliseException si l'adresse e-mail existe déjà (course entre deux inscriptions)
 */
final class UserRegistrar
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ManagerRegistry $managerRegistry,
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

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Doublon simultané : l'EntityManager est fermé après l'exception, on le réinitialise
            // pour que la suite de la requête (rendu du formulaire, menus) puisse interroger la base.
            $this->managerRegistry->resetManager();

            throw new EmailDejaUtiliseException('Adresse e-mail déjà utilisée.', 0, $e);
        }

        return $user;
    }
}
