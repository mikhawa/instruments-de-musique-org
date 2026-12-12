<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Product;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class StockAdminTest extends AdminWebTestCase
{
    private const RACINE = 'stock_adjustment_form';

    private function urlStock(string $slug = 'luth-test'): string
    {
        return $this->urlAdmin('admin_produits_stock', ['entityId' => $slug]);
    }

    private function stockEnBase(string $slug = 'luth-test'): ?int
    {
        return $this->em()->find(Product::class, $slug)?->getStock();
    }

    private function modifierStockEnSql(int $stock, string $slug = 'luth-test'): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('UPDATE product SET stock = ? WHERE slug = ?', [$stock, $slug]);
    }

    private function ouvrir(): Crawler
    {
        $this->connecterAdmin();

        return $this->client->request('GET', $this->urlStock());
    }

    public function testFormulairePrerempliAvecLeStockCourant(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 5]);
        $crawler = $this->ouvrir();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Stock actuel : 5', 'Le stock actuel doit être affiché.');
        self::assertSame('5', $crawler->filter('[name="'.self::RACINE.'[expectedStock]"]')->attr('value'), 'Le stock attendu doit être le stock courant.');
        self::assertSame('5', $crawler->filter('[name="'.self::RACINE.'[newStock]"]')->attr('value'), 'Le nouveau stock doit être prérempli.');
    }

    public function testPassageDeCinqAHuit(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['newStock' => '8']);

        self::assertResponseStatusCodeSame(303, 'Un ajustement valide doit rediriger en 303.');
        self::assertStringContainsString('/admin/produits/luth-test', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(8, $this->stockEnBase(), 'Le stock doit passer à 8.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Stock de « Luth » : 5 → 8.', 'Le flash de succès est attendu.');
    }

    public function testNomDeProduitEchappeDansLeFlash(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => '<script>x</script>', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['newStock' => '8']);
        $this->client->followRedirect();

        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html, 'Le nom doit être échappé dans le flash.');
        self::assertStringNotContainsString('<script>x</script>', $html, 'Aucune balise injectée par le flash.');
    }

    public function testMemeValeurLaisseLeStockInchange(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['newStock' => '5']);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(5, $this->stockEnBase(), 'Le stock doit rester à 5.');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Le stock est inchangé.', 'Le flash d\'information est attendu.');
    }

    public function testStockAttenduPerimeRefuseSansEcraser(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $form = $this->formulaire($crawler);

        $this->modifierStockEnSql(3);
        $crawler = $this->soumettre($form, self::RACINE, ['newStock' => '8']);

        self::assertResponseIsSuccessful('Le formulaire doit être réaffiché.');
        self::assertSame(3, $this->stockEnBase(), 'Le stock concurrent ne doit pas être écrasé.');
        self::assertSelectorTextContains('body', 'Le stock a changé entre-temps (3 actuellement)', 'Le flash d\'avertissement est attendu.');
        self::assertSelectorTextContains('body', 'Stock actuel : 3');
        self::assertSame('3', $crawler->filter('[name="'.self::RACINE.'[expectedStock]"]')->attr('value'), 'Le stock attendu doit être mis à jour.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function valeursInvalides(): iterable
    {
        yield 'négative' => ['-1'];
        yield 'au-delà du plafond' => ['1000001'];
    }

    #[DataProvider('valeursInvalides')]
    public function testValeurInvalideRefusee(string $valeur): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['newStock' => $valeur]);

        self::assertResponseStatusCodeSame(422, 'Une valeur hors bornes doit être refusée.');
        self::assertSame(5, $this->stockEnBase(), 'Le stock ne doit pas changer.');
    }

    public function testJetonCsrfInvalideSansEcriture(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $this->soumettre($this->formulaire($crawler), self::RACINE, ['newStock' => '8', '_token' => 'invalide']);

        self::assertResponseStatusCodeSame(422, 'Un jeton invalide doit invalider le formulaire.');
        self::assertSame(5, $this->stockEnBase(), 'Aucune écriture ne doit avoir lieu.');
    }

    public function testProduitSupprimeEntreTempsDonne404(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'name' => 'Luth', 'stock' => 5]);
        $crawler = $this->ouvrir();
        $form = $this->formulaire($crawler);

        self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement('DELETE FROM product WHERE slug = ?', ['luth-test']);
        $this->client->catchExceptions(true);
        $this->soumettre($form, self::RACINE, ['newStock' => '8']);

        // EasyAdmin résout l'entité avant l'action : le cas ProductGone du contrôleur n'est pas atteignable en HTTP.
        self::assertResponseStatusCodeSame(404, 'Un produit disparu doit donner une 404.');
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test']);
        $this->client->request('GET', $this->urlStock());

        self::assertResponseRedirects('/connexion', null, 'Un anonyme doit être redirigé vers la connexion.');
    }

    public function testRoleUserRefuse(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test', 'stock' => 5]);
        $this->connecter();
        $this->client->request('GET', $this->urlStock());
        self::assertResponseStatusCodeSame(403, 'Un client ne doit pas voir la page.');

        $this->client->request('POST', $this->urlStock(), [self::RACINE => ['newStock' => '9', 'expectedStock' => '5']]);
        self::assertResponseStatusCodeSame(403, 'Un client ne doit pas pouvoir poster.');
        self::assertSame(5, $this->stockEnBase());
    }

    public function testActionPresenteSurIndexEtDetail(): void
    {
        ProductFactory::createOne(['slug' => 'luth-test']);
        $this->connecterAdmin();

        foreach (['admin_produits_index' => [], 'admin_produits_detail' => ['entityId' => 'luth-test']] as $route => $params) {
            $crawler = $this->client->request('GET', $this->urlAdmin($route, $params));
            self::assertResponseIsSuccessful();
            self::assertGreaterThan(0, $crawler->filter('a[href*="/admin/produits/luth-test/stock"]')->count(), \sprintf('L\'action doit figurer sur « %s ».', $route));
            self::assertStringContainsString('Ajuster le stock', (string) $this->client->getResponse()->getContent());
        }
    }

    public function testLienDuCompteurEpuisesListeLesBonsProduits(): void
    {
        ProductFactory::createOne(['slug' => 'epuise-publie', 'name' => 'Epuise publie', 'stock' => 0, 'isPublished' => true]);
        ProductFactory::createOne(['slug' => 'en-stock-publie', 'name' => 'En stock publie', 'stock' => 4, 'isPublished' => true]);
        ProductFactory::createOne(['slug' => 'epuise-cache', 'name' => 'Epuise cache', 'stock' => 0, 'isPublished' => false]);
        $this->connecterAdmin();

        $crawler = $this->client->request('GET', $this->urlAdmin('admin'));
        $lien = $crawler->filter('a[href*="filters"]')->first();
        self::assertSame('1', trim($lien->text()), 'Le compteur doit afficher 1 produit épuisé.');

        $this->client->request('GET', (string) $lien->attr('href'));
        self::assertResponseIsSuccessful('Le lien du compteur doit mener à un index valide.');
        $contenu = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Epuise publie', $contenu, 'Le produit publié épuisé doit être listé.');
        self::assertStringNotContainsString('En stock publie', $contenu, 'Un produit en stock ne doit pas être listé.');
        self::assertStringNotContainsString('Epuise cache', $contenu, 'Un produit dépublié ne doit pas être listé.');
    }
}
