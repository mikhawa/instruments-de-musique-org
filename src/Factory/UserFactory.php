<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Par défaut le mot de passe n'est pas haché (tests rapides) ; {@see self::avecMotDePasse()} le hache avec le hasher Symfony.
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ?UserPasswordHasherInterface $passwordHasher = null)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * Utilisateur dont le mot de passe en clair est haché à la création.
     */
    public function avecMotDePasse(string $motDePasse): static
    {
        return $this->afterInstantiate(function (User $user) use ($motDePasse): void {
            if (null === $this->passwordHasher) {
                throw new \LogicException('Le hasher de mots de passe n\'est pas disponible : utiliser la factory via le conteneur.');
            }
            $user->setPassword($this->passwordHasher->hashPassword($user, $motDePasse));
        });
    }

    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'password' => 'mot-de-passe-factice-non-hache',
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
        ];
    }
}
