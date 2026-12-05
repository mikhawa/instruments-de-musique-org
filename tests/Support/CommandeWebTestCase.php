<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Symfony\Component\Uid\Uuid;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Base des tests fonctionnels du tunnel de commande : client connecté, commandes par le chemin réel, jetons CSRF.
 */
abstract class CommandeWebTestCase extends WebTestCase
{
    use CreeDesCommandes;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    /**
     * Crée (ou reçoit) un utilisateur et le connecte sans passer par le formulaire.
     *
     * @param list<string> $roles
     */
    protected function connecter(?User $user = null, array $roles = []): User
    {
        $user ??= UserFactory::createOne(['roles' => $roles]);
        $this->client->loginUser($user);

        return $user;
    }

    protected function ajouterAuPanier(string $slug, int $quantite = 1): void
    {
        $this->createLiveComponent('AddToCartButton', ['slug' => $slug, 'quantity' => $quantite], $this->client)->call('add');
        // Le testeur de composants Live désactive la capture des exceptions : on la rétablit pour obtenir de vraies réponses 404 / 403.
        $this->client->catchExceptions(true);
    }

    protected function relireCommande(Uuid $id): Order
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Order::class, $id) ?? self::fail('Commande introuvable en base.');
    }

    protected function nombreDeCommandes(): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    /**
     * Jeton CSRF valide pour la session du client, pour un identifiant arbitraire : nécessaire pour prouver qu'un refus
     * (404 d'un tiers) ne dépend pas d'un jeton invalide. À appeler après au moins une requête du client.
     */
    protected function jetonCsrfDeLaSession(string $identifiant): string
    {
        $requete = $this->client->getRequest();
        $pile = new RequestStack();
        $pile->push($requete);
        $gestionnaire = new CsrfTokenManager(new UriSafeTokenGenerator(), new SessionTokenStorage($pile));
        $jeton = $gestionnaire->getToken($identifiant)->getValue();
        $requete->getSession()->save();

        return $jeton;
    }
}
