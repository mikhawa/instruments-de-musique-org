<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\InstrumentFamily;
use App\Entity\Menu;
use App\Factory\InstrumentFactory;
use App\Factory\InstrumentFamilyFactory;
use App\Factory\MenuFactory;
use App\Factory\MenuItemFactory;
use App\Factory\ProductFactory;
use App\Story\DemoStory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Front public (étape 6) : pages, 404, menus, nettoyage du HTML riche.
 */
final class FrontPublicTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    /**
     * Requête GET après avoir vidé l'identity map : les entités créées par les factories partagent le
     * conteneur du client et auraient des collections déjà initialisées (non filtrées par les repositories).
     */
    private function get(string $url): void
    {
        static::getContainer()->get('doctrine')->getManager()->clear();
        $this->client->request('GET', $url);
    }

    public function testAccueilListeLesFamillesPubliees(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'cordes', 'name' => 'Cordes visibles']);
        InstrumentFamilyFactory::createOne(['slug' => 'secrete', 'name' => 'Famille cachée', 'isPublished' => false]);

        $client = $this->client;
        $this->get('/');

        self::assertResponseIsSuccessful('L\'accueil doit répondre 200.');
        self::assertSelectorTextContains('body', 'Cordes visibles');
        self::assertStringNotContainsString('Famille cachée', (string) $client->getResponse()->getContent(), 'Une famille non publiée ne doit pas apparaître.');
    }

    public function testPageFamilleAfficheSesInstrumentsPubliesSeulement(): void
    {
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'vents', 'name' => 'Les vents', 'presentation' => '<p>Souffle et anches</p>']);
        InstrumentFactory::createOne(['slug' => 'flute', 'name' => 'Flûte traversière', 'family' => $famille, 'position' => 1]);
        InstrumentFactory::createOne(['slug' => 'cache', 'name' => 'Instrument masqué', 'family' => $famille, 'isPublished' => false]);

        $client = $this->client;
        $this->get('/familles/vents');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Les vents');
        self::assertSelectorTextContains('body', 'Souffle et anches');
        self::assertSelectorExists('a[href="/instruments/flute"]', 'Le lien vers l\'instrument publié est attendu.');
        self::assertSelectorNotExists('a[href="/instruments/cache"]', 'L\'instrument non publié ne doit pas être listé.');
        self::assertStringNotContainsString('Instrument masqué', (string) $client->getResponse()->getContent());
    }

    public function testPageInstrumentAfficheHistoireEtProduitsPublies(): void
    {
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes', 'name' => 'Cordes']);
        $instrument = InstrumentFactory::createOne([
            'slug' => 'violon', 'name' => 'Violon', 'family' => $famille,
            'presentation' => '<p>Présentation violon</p>', 'history' => '<p>Histoire née à Crémone</p>',
        ]);
        ProductFactory::createOne(['slug' => 'violon-stradi', 'name' => 'Violon Stradi', 'instrument' => $instrument]);
        ProductFactory::createOne(['slug' => 'violon-cache', 'name' => 'Violon caché', 'instrument' => $instrument, 'isPublished' => false]);

        $client = $this->client;
        $this->get('/instruments/violon');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Violon');
        self::assertSelectorTextContains('body', 'Présentation violon');
        self::assertSelectorTextContains('body', 'Histoire née à Crémone');
        self::assertSelectorExists('a[href="/familles/cordes"]', 'Le lien vers la famille est attendu.');
        self::assertSelectorExists('a[href="/produits/violon-stradi"]');
        self::assertSelectorNotExists('a[href="/produits/violon-cache"]', 'Un produit non publié ne doit pas être listé.');
    }

    public function testFilDArianeDeLaPageFamille(): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'vents', 'name' => 'Les vents']);

        $this->get('/familles/vents');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, 'nav[aria-label="Fil d\'Ariane"] ol > li');
        self::assertSelectorTextContains('nav[aria-label="Fil d\'Ariane"] li:first-child a[href="/"]', 'Accueil');
        self::assertSelectorCount(1, 'nav[aria-label="Fil d\'Ariane"] [aria-current="page"]');
        self::assertSelectorTextSame('nav[aria-label="Fil d\'Ariane"] li:last-child[aria-current="page"]', 'Les vents');
    }

    public function testFilDArianeDeLaPageInstrument(): void
    {
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes', 'name' => 'Cordes']);
        InstrumentFactory::createOne(['slug' => 'violon', 'name' => 'Violon', 'family' => $famille]);

        $this->get('/instruments/violon');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, 'nav[aria-label="Fil d\'Ariane"] ol > li');
        self::assertSelectorTextContains('nav[aria-label="Fil d\'Ariane"] a[href="/"]', 'Accueil');
        self::assertSelectorTextContains('nav[aria-label="Fil d\'Ariane"] a[href="/familles/cordes"]', 'Cordes');
        self::assertSelectorCount(1, 'nav[aria-label="Fil d\'Ariane"] [aria-current="page"]');
        self::assertSelectorTextSame('nav[aria-label="Fil d\'Ariane"] li:last-child[aria-current="page"]', 'Violon');
    }

    public function testListeEtDetailProduitsAffichentLePrixEnEuros(): void
    {
        ProductFactory::createOne([
            'slug' => 'harpe', 'name' => 'Harpe celtique', 'priceExclVatInCents' => 10000,
            'vatRateBasisPoints' => 2100, 'stock' => 3, 'description' => '<p>Belle harpe</p>',
        ]);
        ProductFactory::createOne(['slug' => 'invisible', 'name' => 'Produit invisible', 'isPublished' => false]);

        $client = $this->client;
        $this->get('/produits');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/produits/harpe"]');
        self::assertSelectorNotExists('a[href="/produits/invisible"]', 'Le produit non publié ne doit pas être listé.');
        self::assertStringContainsString("121,00\u{00A0}€", (string) $client->getResponse()->getContent(), 'Prix TTC attendu : 100 HT + 21 % = 121,00 €.');

        $this->get('/produits/harpe');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Harpe celtique');
        self::assertSelectorTextContains('body', 'Belle harpe');
        self::assertSelectorTextContains('body', 'En stock');
        self::assertStringContainsString("100,00\u{00A0}€", (string) $client->getResponse()->getContent());
    }

    public function testImageDeCarteProduitPorteSrcsetDimensionsEtAlt(): void
    {
        ProductFactory::createOne(['slug' => 'viole', 'name' => 'Viole de gambe', 'imageFilename' => 'viole.png']);

        $this->get('/produits');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.product-card img[srcset][width][height][alt]:not([alt=""])');
        self::assertSelectorExists('.product-card img[loading="lazy"]');
        self::assertSelectorTextContains('.product-card h2.product-title', 'Viole de gambe');

        // L'image principale d'une fiche n'est pas différée.
        $this->get('/produits/viole');
        self::assertSelectorExists('.product-figure img[srcset][width][height][alt="Viole de gambe"]');
        self::assertSelectorNotExists('.product-figure img[loading]');
    }

    public function testFicheProduitAfficheUnFilDArianeEnListe(): void
    {
        ProductFactory::createOne(['slug' => 'luth', 'name' => 'Luth ancien', 'stock' => 2]);

        $this->get('/produits/luth');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(3, 'nav[aria-label="Fil d\'Ariane"] ol > li');
        self::assertSelectorTextContains('nav[aria-label="Fil d\'Ariane"] a[href="/produits"]', 'Instruments en vente');
        self::assertSelectorTextSame('nav[aria-label="Fil d\'Ariane"] li:last-child[aria-current="page"]', 'Luth ancien');
    }

    public function testProduitEpuiseAfficheEpuise(): void
    {
        ProductFactory::createOne(['slug' => 'epuise', 'stock' => 0]);

        $client = $this->client;
        $this->get('/produits/epuise');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Épuisé');
    }

    public function testLeScriptInjecteEstNettoye(): void
    {
        $famille = InstrumentFamilyFactory::createOne([
            'slug' => 'piege', 'presentation' => '<p>Texte sûr</p><script>alert("xss-famille")</script>',
        ]);
        InstrumentFactory::createOne([
            'slug' => 'piege-i', 'family' => $famille,
            'presentation' => '<p>ok</p><script>alert("xss-instrument")</script>',
            'history' => '<p>ok</p><img src=x onerror="alert(1)">',
        ]);
        ProductFactory::createOne(['slug' => 'piege-p', 'description' => '<p>ok</p><script>alert("xss-produit")</script>']);

        $client = $this->client;
        foreach (['/familles/piege', '/instruments/piege-i', '/produits/piege-p'] as $url) {
            $this->get($url);
            self::assertResponseIsSuccessful();
            $html = (string) $client->getResponse()->getContent();
            self::assertStringNotContainsString('alert("xss', $html, "Le script injecté ne doit pas apparaître sur $url.");
            self::assertStringNotContainsString('onerror', $html, "Les attributs d'événements doivent être retirés sur $url.");
        }
        $this->get('/familles/piege');
        self::assertSelectorTextContains('body', 'Texte sûr');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsIntrouvables(): iterable
    {
        yield 'famille inconnue' => ['/familles/inconnue'];
        yield 'famille non publiée' => ['/familles/famille-off'];
        yield 'instrument inconnu' => ['/instruments/inconnu'];
        yield 'instrument non publié' => ['/instruments/instrument-off'];
        yield 'instrument d\'une famille non publiée' => ['/instruments/instrument-famille-off'];
        yield 'produit inconnu' => ['/produits/inconnu'];
        yield 'produit non publié' => ['/produits/produit-off'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('urlsIntrouvables')]
    public function testContenuIntrouvableOuNonPublieRenvoie404(string $url): void
    {
        InstrumentFamilyFactory::createOne(['slug' => 'famille-off', 'isPublished' => false]);
        $familleOff = InstrumentFamilyFactory::createOne(['slug' => 'famille-cachee', 'isPublished' => false]);
        $famillePubliee = InstrumentFamilyFactory::createOne(['slug' => 'famille-ok']);
        InstrumentFactory::createOne(['slug' => 'instrument-off', 'family' => $famillePubliee, 'isPublished' => false]);
        InstrumentFactory::createOne(['slug' => 'instrument-famille-off', 'family' => $familleOff, 'isPublished' => true]);
        ProductFactory::createOne(['slug' => 'produit-off', 'isPublished' => false]);

        $client = $this->client;
        $this->get($url);

        self::assertResponseStatusCodeSame(404, "$url doit renvoyer 404.");
    }

    public function testMenuPrincipalTrieMasqueEtRespectePublication(): void
    {
        $familleOk = InstrumentFamilyFactory::createOne(['slug' => 'ok', 'name' => 'Famille OK']);
        $familleOff = InstrumentFamilyFactory::createOne(['slug' => 'off', 'name' => 'Famille OFF', 'isPublished' => false]);
        $instrOff = InstrumentFactory::createOne(['slug' => 'i-off', 'name' => 'Instr OFF', 'family' => $familleOk, 'isPublished' => false]);
        $instrFamOff = InstrumentFactory::createOne(['slug' => 'i-fam-off', 'name' => 'Instr FamOFF', 'family' => $familleOff]);
        $instrOk = InstrumentFactory::createOne(['slug' => 'i-ok', 'name' => 'Instr OK', 'family' => $familleOk]);

        $menu = MenuFactory::createOne(['slug' => 'principal', 'name' => 'Principal']);
        $cible = static fn (array $c): array => $c + ['menu' => $menu, 'url' => null];
        MenuItemFactory::createOne($cible(['label' => 'Troisième', 'url' => '/contact', 'position' => 30]));
        MenuItemFactory::createOne($cible(['label' => 'Premier famille', 'targetFamily' => $familleOk, 'position' => 10]));
        MenuItemFactory::createOne($cible(['label' => 'Deuxième instrument', 'targetInstrument' => $instrOk, 'position' => 20]));
        MenuItemFactory::createOne($cible(['label' => 'Entrée dépubliée', 'url' => '/x', 'position' => 5, 'isPublished' => false]));
        MenuItemFactory::createOne($cible(['label' => 'Vers famille off', 'targetFamily' => $familleOff, 'position' => 6]));
        MenuItemFactory::createOne($cible(['label' => 'Vers instrument off', 'targetInstrument' => $instrOff, 'position' => 7]));
        MenuItemFactory::createOne($cible(['label' => 'Vers instrument famille off', 'targetInstrument' => $instrFamOff, 'position' => 8]));

        $client = $this->client;
        $this->get('/');

        self::assertResponseIsSuccessful();
        $libelles = $client->getCrawler()->filter('nav.main-nav li a')->each(static fn ($n) => trim($n->text()));
        self::assertSame(['Premier famille', 'Deuxième instrument', 'Troisième'], $libelles, 'Entrées publiées uniquement, triées par position.');
        self::assertSelectorExists('nav.main-nav a[href="/familles/ok"]');
        self::assertSelectorExists('nav.main-nav a[href="/instruments/i-ok"]');
        self::assertSelectorExists('nav.main-nav a[href="/contact"]');
    }

    public function testMenuPrincipalNonPublieOuAbsentNeRendRien(): void
    {
        $menu = MenuFactory::createOne(['slug' => 'principal', 'isPublished' => false]);
        MenuItemFactory::createOne(['menu' => $menu, 'label' => 'Ne doit pas sortir']);

        $client = $this->client;
        $this->get('/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('nav.main-nav ul', 'Un menu non publié ne rend rien.');

        $this->get('/produits');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Ne doit pas sortir', (string) $client->getResponse()->getContent());
    }

    public function testLienDEvitementPresentEtSaCibleExiste(): void
    {
        $this->get('/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a.skip-link[href="#contenu"]');
        self::assertSelectorExists('main#contenu[tabindex="-1"]');
        self::assertSelectorExists('header.site-header nav.main-nav');
        self::assertSelectorExists('footer.site-footer');
    }

    public function testAriaCurrentSeulementSurLEntreeDeLaPageCourante(): void
    {
        $cordes = InstrumentFamilyFactory::createOne(['slug' => 'cordes', 'name' => 'Cordes']);
        $vents = InstrumentFamilyFactory::createOne(['slug' => 'vents', 'name' => 'Vents']);
        $menu = MenuFactory::createOne(['slug' => 'principal']);
        MenuItemFactory::createOne(['menu' => $menu, 'label' => 'Cordes', 'targetFamily' => $cordes, 'url' => null, 'position' => 1]);
        MenuItemFactory::createOne(['menu' => $menu, 'label' => 'Vents', 'targetFamily' => $vents, 'url' => null, 'position' => 2]);
        MenuItemFactory::createOne(['menu' => $menu, 'label' => 'Libre', 'url' => '/produits', 'position' => 3]);

        $this->get('/familles/cordes');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'nav.main-nav a[aria-current="page"]');
        self::assertSelectorExists('nav.main-nav a[href="/familles/cordes"][aria-current="page"]');

        $this->get('/produits');
        self::assertSelectorCount(1, 'nav.main-nav a[aria-current="page"]');
        self::assertSelectorExists('nav.main-nav a[href="/produits"][aria-current="page"]');

        $this->get('/');
        self::assertSelectorNotExists('nav.main-nav a[aria-current]');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function typesDeFlash(): iterable
    {
        yield 'success' => ['success', 'alert-success', 'status'];
        yield 'info' => ['info', 'alert-info', 'status'];
        yield 'warning' => ['warning', 'alert-warning', 'status'];
        yield 'error' => ['error', 'alert-danger', 'alert'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('typesDeFlash')]
    public function testLesFlashsSontCentralisesEtAffichesUneSeuleFois(string $type, string $classe, string $role): void
    {
        /** @var \Symfony\Component\HttpFoundation\Session\Session $session */
        $session = static::getContainer()->get('session.factory')->createSession();
        $session->getFlashBag()->add($type, 'Message <b>échappé</b>');
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $this->get('/');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '.alert');
        self::assertSelectorExists(\sprintf('.alert.%s[role="%s"]', $classe, $role));
        if ('error' === $type) {
            self::assertSelectorExists('.alert.alert-error');
        }
        self::assertSelectorTextContains('.alert', 'Message <b>échappé</b>');
        self::assertSelectorNotExists('.alert b');
        self::assertStringContainsString('Message &lt;b&gt;', (string) $this->client->getResponse()->getContent());
    }

    public function testMenuDeLaFamilleAfficheSurPagesFamilleEtInstrument(): void
    {
        $famille = InstrumentFamilyFactory::createOne(['slug' => 'cordes']);
        InstrumentFactory::createOne(['slug' => 'guitare', 'family' => $famille]);
        $menu = MenuFactory::createOne(['slug' => 'menu-cordes', 'family' => $famille]);
        MenuItemFactory::createOne(['menu' => $menu, 'label' => 'Lien des cordes', 'url' => '/cordes-info']);

        $autre = InstrumentFamilyFactory::createOne(['slug' => 'vents']);
        $menuOff = MenuFactory::createOne(['slug' => 'menu-vents', 'family' => $autre, 'isPublished' => false]);
        MenuItemFactory::createOne(['menu' => $menuOff, 'label' => 'Lien des vents', 'url' => '/vents-info']);

        $client = $this->client;
        foreach (['/familles/cordes', '/instruments/guitare'] as $url) {
            $this->get($url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('nav.sub-nav a[href="/cordes-info"]', "Le menu de la famille est attendu sur $url.");
        }

        $this->get('/familles/vents');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('nav.sub-nav', 'Menu de famille non publié : aucune sous-navigation.');
    }

    public function testChaqueFamillePublieeDeLaDemoStoryAUnMenuPublie(): void
    {
        DemoStory::load();
        $em = static::getContainer()->get('doctrine')->getManager();

        $familles = $em->getRepository(InstrumentFamily::class)->findBy(['isPublished' => true]);
        self::assertNotEmpty($familles);
        $menus = static::getContainer()->get(\App\Repository\MenuRepository::class);
        foreach ($familles as $famille) {
            self::assertNotNull(
                $menus->findPublishedSlugByFamily($famille),
                sprintf('La famille « %s » doit avoir un menu publié.', $famille->getName()),
            );
        }
        self::assertNotNull($em->getRepository(Menu::class)->find('principal'), 'Le menu principal doit exister.');
    }
}
