<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\UserFactory;
use App\Tests\Support\CommandeWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Navigation du compte, connexion et inscription : l'entrée active porte aria-current="page".
 */
final class NavigationCompteFonctionnelTest extends CommandeWebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pagesDuCompte(): iterable
    {
        yield 'compte' => ['/compte', 'Mon compte'];
        yield 'commandes' => ['/compte/commandes', 'Mes commandes'];
        yield 'adresses' => ['/compte/adresses', 'Mes adresses'];
        yield 'nouvelle adresse (section parente)' => ['/compte/adresses/nouvelle', 'Mes adresses'];
        yield 'suppression' => ['/compte/supprimer', 'Supprimer mon compte'];
    }

    #[DataProvider('pagesDuCompte')]
    public function testLEntreeActiveEstMarquee(string $url, string $libelle): void
    {
        $this->connecter(UserFactory::createOne());

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.account-nav a[aria-current="page"]');
        self::assertSelectorTextContains('.account-nav a[aria-current="page"]', $libelle);
    }

    public function testLeDetailDUneCommandeActiveMesCommandes(): void
    {
        $moi = UserFactory::createOne();
        $order = $this->passerCommande($moi);
        $this->connecter($moi);

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.account-nav a[aria-current="page"]', 'Mes commandes');
    }

    public function testLeLienActifConnexionEtInscription(): void
    {
        $this->client->request('GET', '/connexion');
        self::assertSelectorCount(1, '.auth-switch a[aria-current="page"]');
        self::assertSelectorTextContains('.auth-switch a[aria-current="page"]', 'Connexion');

        $this->client->request('GET', '/inscription');
        self::assertSelectorCount(1, '.auth-switch a[aria-current="page"]');
        self::assertSelectorTextContains('.auth-switch a[aria-current="page"]', 'Inscription');
    }
}
