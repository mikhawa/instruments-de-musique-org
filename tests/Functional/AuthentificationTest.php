<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Authentification (étape 7) : connexion, déconnexion, inscription, contrôle d'accès.
 */
final class AuthentificationTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private const MOT_DE_PASSE = 'un-mot-de-passe-solide-2026';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    private function seConnecter(string $email, string $motDePasse): void
    {
        $this->client->request('GET', '/connexion');
        $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $motDePasse]);
    }

    public function testConnexionReussie(): void
    {
        UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE)->create(['email' => 'jean@example.test']);

        $this->seConnecter('jean@example.test', self::MOT_DE_PASSE);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorExists('a[href="/compte"]');
    }

    public function testConnexionAvecMauvaisMotDePasse(): void
    {
        UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE)->create(['email' => 'jean@example.test']);

        $this->seConnecter('jean@example.test', 'mauvais');

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-error');
        self::assertInputValueSame('_username', 'jean@example.test');
    }

    public function testCompteAnonymiseRefuse(): void
    {
        $user = UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE)->create(['email' => 'ancien@example.test']);
        // Hash valide du mot de passe de test : seul le UserChecker peut refuser la connexion.
        $hash = static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::MOT_DE_PASSE);
        $user->anonymize('ancien@example.test', $hash);
        \Zenstruck\Foundry\Persistence\save($user);

        $this->seConnecter('ancien@example.test', self::MOT_DE_PASSE);

        self::assertResponseRedirects('/connexion');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Identifiants invalides.');
    }

    public function testMessageErreurEnFrancaisPourMauvaisMotDePasse(): void
    {
        UserFactory::new()->avecMotDePasse(self::MOT_DE_PASSE)->create(['email' => 'jean@example.test']);

        $this->seConnecter('jean@example.test', 'mauvais');
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-error', 'Identifiants invalides.');
    }

    public function testInscriptionDomaineAnonymeRefuse(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('S\'inscrire', [
            'registration_form[email]' => 'x@anonyme.invalid',
            'registration_form[firstName]' => 'Bob',
            'registration_form[lastName]' => 'Dupont',
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'domaine d\'adresse e-mail n\'est pas autorisé');
    }

    public function testInscriptionLimiteeParIp(): void
    {
        // Limiteur de débit : on le remplace par un limiteur à 1 requête pour vérifier le 429.
        $limiter = new RateLimiterFactory(
            ['id' => 'inscription', 'policy' => 'sliding_window', 'limit' => 1, 'interval' => '1 hour'],
            new InMemoryStorage(),
        );
        $this->client->disableReboot();
        static::getContainer()->set('limiter.inscription', $limiter);

        $donnees = [
            'registration_form[email]' => 'court@example.test',
            'registration_form[firstName]' => 'Bob',
            'registration_form[lastName]' => 'Dupont',
            'registration_form[plainPassword][first]' => 'court',
            'registration_form[plainPassword][second]' => 'court',
        ];
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('S\'inscrire', $donnees);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/inscription');
        $this->client->submitForm('S\'inscrire', $donnees);
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('body', 'Trop');
    }

    public function testCompteRedirigeVersConnexionSiAnonyme(): void
    {
        $this->client->request('GET', '/compte');

        self::assertResponseRedirects('/connexion');
    }

    public function testCompteAccessibleConnecte(): void
    {
        $user = UserFactory::createOne(['firstName' => 'Marie', 'lastName' => 'Curie']);

        $this->client->loginUser($user);
        $this->client->request('GET', '/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Marie Curie');
    }

    /**
     * Le dashboard EasyAdmin n'existe pas encore (aucune route /admin, donc 404 avant le pare-feu) :
     * on vérifie la règle d'access_control et la hiérarchie des rôles directement.
     */
    public function testAdminReserveAuRoleAdmin(): void
    {
        $conteneur = static::getContainer();
        [$attributs] = $conteneur->get('security.access_map')->getPatterns(Request::create('/admin'));
        self::assertSame(['ROLE_ADMIN'], $attributs);

        $hierarchie = $conteneur->get('security.role_hierarchy');
        self::assertNotContains('ROLE_ADMIN', $hierarchie->getReachableRoleNames(['ROLE_USER']), 'ROLE_USER ne doit pas atteindre ROLE_ADMIN.');
        self::assertContains('ROLE_USER', $hierarchie->getReachableRoleNames(['ROLE_ADMIN']));
    }

    public function testDeconnexion(): void
    {
        $this->client->loginUser(UserFactory::createOne());
        $crawler = $this->client->request('GET', '/compte');
        $lien = $crawler->filter('a[href^="/deconnexion"]')->link();

        $this->client->click($lien);
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/compte');
        self::assertResponseRedirects('/connexion');
    }

    public function testInscriptionReussie(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('S\'inscrire', [
            'registration_form[email]' => 'Nouveau@Example.test',
            'registration_form[firstName]' => 'Alice',
            'registration_form[lastName]' => 'Martin',
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);

        self::assertResponseRedirects('/compte');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Alice Martin');

        $user = static::getContainer()->get('doctrine')->getRepository(User::class)->findOneBy(['email' => 'nouveau@example.test']);
        self::assertNotNull($user);
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertNotSame(self::MOT_DE_PASSE, $user->getPassword());
    }

    public function testInscriptionEmailEnDoubleRefusee(): void
    {
        UserFactory::createOne(['email' => 'pris@example.test']);

        $this->client->request('GET', '/inscription');
        $this->client->submitForm('S\'inscrire', [
            'registration_form[email]' => 'pris@example.test',
            'registration_form[firstName]' => 'Bob',
            'registration_form[lastName]' => 'Dupont',
            'registration_form[plainPassword][first]' => self::MOT_DE_PASSE,
            'registration_form[plainPassword][second]' => self::MOT_DE_PASSE,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'déjà utilisée');
    }

    public function testInscriptionMotDePasseTropCourt(): void
    {
        $this->client->request('GET', '/inscription');
        $this->client->submitForm('S\'inscrire', [
            'registration_form[email]' => 'court@example.test',
            'registration_form[firstName]' => 'Bob',
            'registration_form[lastName]' => 'Dupont',
            'registration_form[plainPassword][first]' => 'court',
            'registration_form[plainPassword][second]' => 'court',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'au moins 12 caractères');
    }

    public function testConnecteRedirigeDepuisConnexionEtInscription(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/connexion');
        self::assertResponseRedirects('/');
        $this->client->request('GET', '/inscription');
        self::assertResponseRedirects('/');
    }
}
