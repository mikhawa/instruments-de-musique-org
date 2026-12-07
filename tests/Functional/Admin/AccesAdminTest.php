<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use PHPUnit\Framework\Attributes\DataProvider;

final class AccesAdminTest extends AdminWebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function routes(): iterable
    {
        yield 'tableau de bord' => ['admin'];
        yield 'index des familles' => ['admin_familles_index'];
        yield 'index des instruments' => ['admin_instruments_index'];
        yield 'index des menus' => ['admin_menus_index'];
        yield 'index des entrées de menu' => ['admin_entrees_menu_index'];
        yield 'index des produits' => ['admin_produits_index'];
    }

    #[DataProvider('routes')]
    public function testAnonymeEstRedirigeVersLaConnexion(string $route): void
    {
        $this->client->request('GET', $this->urlAdmin($route));

        self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être redirigé vers la connexion.');
    }

    #[DataProvider('routes')]
    public function testRoleUserEstRefuse(string $route): void
    {
        $this->connecter();
        $this->client->request('GET', $this->urlAdmin($route));

        self::assertResponseStatusCodeSame(403, 'Un simple client ne doit pas accéder à l\'administration.');
    }

    #[DataProvider('routes')]
    public function testAdminAccede(string $route): void
    {
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin($route));

        self::assertResponseIsSuccessful('Un administrateur doit accéder à la page.');
    }
}
