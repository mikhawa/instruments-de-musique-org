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
        yield 'index des commandes' => ['admin_commandes_index'];
        yield 'index des utilisateurs' => ['admin_utilisateurs_index'];
        yield 'index des zones de livraison' => ['admin_zones_livraison_index'];
        yield 'index des pays livrés' => ['admin_pays_livres_index'];
        yield 'nouveau pays livré' => ['admin_pays_livres_new'];
        yield 'nouvelle zone de livraison' => ['admin_zones_livraison_new'];
        yield 'nouvel utilisateur' => ['admin_utilisateurs_new'];
        yield 'nouvelle commande' => ['admin_commandes_new'];

        // Points d'entrée annexes de chaque CRUD : autocomplétion et formulaire de filtres.
        foreach (['familles', 'instruments', 'menus', 'entrees_menu', 'produits', 'commandes', 'utilisateurs', 'zones_livraison', 'pays_livres'] as $crud) {
            yield 'autocomplétion '.$crud => ['admin_'.$crud.'_autocomplete'];
            yield 'filtres '.$crud => ['admin_'.$crud.'_render_filters'];
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function routesAccessiblesEnGet(): iterable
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

    #[DataProvider('routesAccessiblesEnGet')]
    public function testAdminAccede(string $route): void
    {
        $this->connecterAdmin();
        $this->client->request('GET', $this->urlAdmin($route));

        self::assertResponseIsSuccessful('Un administrateur doit accéder à la page.');
    }
}
