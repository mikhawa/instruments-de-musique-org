<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Cart\CartResult;
use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * CartService avec une vraie session (stockage en mémoire) et de vrais produits en base.
 */
final class CartServiceTest extends IntegrationTestCase
{
    private Session $session;
    private CartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->cart = new CartService($stack, self::getContainer()->get(ProductRepository::class));
    }

    private function produit(string $slug, int $stock = 10, int $prix = 1000, int $taux = 2100, bool $publie = true): void
    {
        ProductFactory::createOne([
            'slug' => $slug,
            'name' => 'Produit '.$slug,
            'stock' => $stock,
            'priceExclVatInCents' => $prix,
            'vatRateBasisPoints' => $taux,
            'isPublished' => $publie,
        ]);
    }

    /**
     * Relecture à neuf : vide l'identity map pour que le repository recharge les produits modifiés.
     */
    private function modifier(string $slug, callable $changement): void
    {
        $em = $this->em();
        $product = $em->getRepository(Product::class)->find($slug);
        $changement($product);
        $em->flush();
        $em->clear();
    }

    public function testAjoutSimple(): void
    {
        $this->produit('violon', 5);

        self::assertSame(CartResult::Done, $this->cart->add('violon', 2));
        self::assertSame(['violon' => 2], $this->session->get('cart'), 'La session ne contient que slug => quantité.');
        self::assertSame(2, $this->cart->count());
    }

    public function testQuantiteParDefautEstUn(): void
    {
        $this->produit('violon', 5);

        $this->cart->add('violon');

        self::assertSame(['violon' => 1], $this->session->get('cart'));
    }

    public function testDeuxAjoutsSeCumulent(): void
    {
        $this->produit('violon', 10);

        $this->cart->add('violon', 2);
        $resultat = $this->cart->add('violon', 3);

        self::assertSame(CartResult::Done, $resultat);
        self::assertSame(['violon' => 5], $this->session->get('cart'), 'Les quantités doivent se cumuler.');
    }

    public function testAjoutPlafonneAuStock(): void
    {
        $this->produit('violon', 3);

        $resultat = $this->cart->add('violon', 10);

        self::assertSame(CartResult::Capped, $resultat);
        self::assertSame(['violon' => 3], $this->session->get('cart'), 'La quantité est plafonnée au stock.');
    }

    public function testCumulPlafonneAuStock(): void
    {
        $this->produit('violon', 4);

        $this->cart->add('violon', 3);
        $resultat = $this->cart->add('violon', 3);

        self::assertSame(CartResult::Capped, $resultat);
        self::assertSame(['violon' => 4], $this->session->get('cart'));
    }

    public function testProduitEpuiseRenvoieOutOfStockSansAjout(): void
    {
        $this->produit('violon', 0);

        self::assertSame(CartResult::OutOfStock, $this->cart->add('violon', 1));
        self::assertNull($this->session->get('cart'), 'Rien ne doit être écrit en session.');
    }

    public function testNonRegressionQuantiteMaximaleAvecLigneExistante(): void
    {
        $this->produit('violon', 7);
        $this->cart->add('violon', 2);

        $resultat = $this->cart->add('violon', PHP_INT_MAX);

        self::assertSame(CartResult::Capped, $resultat, 'PHP_INT_MAX ne doit pas provoquer de débordement entier.');
        self::assertSame(['violon' => 7], $this->session->get('cart'), 'La quantité doit être égale au stock.');
    }

    public function testQuantiteMaximaleSansLigneExistante(): void
    {
        $this->produit('violon', 7);

        self::assertSame(CartResult::Capped, $this->cart->add('violon', PHP_INT_MAX));
        self::assertSame(['violon' => 7], $this->session->get('cart'));
    }

    public function testProduitNonPublieEstIgnore(): void
    {
        $this->produit('cache', 5, publie: false);

        self::assertSame(CartResult::Ignored, $this->cart->add('cache'));
        self::assertNull($this->session->get('cart'));
    }

    public function testSlugInconnuEstIgnore(): void
    {
        self::assertSame(CartResult::Ignored, $this->cart->add('inexistant'));
        self::assertNull($this->session->get('cart'));
    }

    public function testSlugMalFormeEstIgnore(): void
    {
        foreach (['Violon', 'a b', 'a--b', '-a', 'a-', "a'; DROP TABLE product;--", '', 'é'] as $slug) {
            self::assertSame(CartResult::Ignored, $this->cart->add($slug), \sprintf('Le slug « %s » doit être ignoré.', $slug));
        }
        self::assertNull($this->session->get('cart'), 'Aucune écriture en session.');
    }

    public function testSlugDePlusDe150CaracteresEstIgnore(): void
    {
        self::assertSame(CartResult::Ignored, $this->cart->add(str_repeat('a', 151)));
        self::assertNull($this->session->get('cart'));
    }

    public function testQuantiteNulleOuNegativeEstIgnoree(): void
    {
        $this->produit('violon', 5);

        self::assertSame(CartResult::Ignored, $this->cart->add('violon', 0));
        self::assertSame(CartResult::Ignored, $this->cart->add('violon', -3));
        self::assertNull($this->session->get('cart'));
    }

    public function testSetQuantityLigneAbsenteEstIgnoree(): void
    {
        $this->produit('violon', 5);

        self::assertSame(CartResult::Ignored, $this->cart->setQuantity('violon', 2));
        self::assertNull($this->session->get('cart'), 'setQuantity ne crée pas de ligne.');
    }

    public function testSetQuantityFixeLaQuantite(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 4);

        self::assertSame(CartResult::Done, $this->cart->setQuantity('violon', 2));
        self::assertSame(['violon' => 2], $this->session->get('cart'));
    }

    public function testSetQuantityZeroOuNegatifRetireLaLigne(): void
    {
        $this->produit('violon', 5);
        $this->produit('harpe', 5);
        $this->cart->add('violon', 2);
        $this->cart->add('harpe', 1);

        self::assertSame(CartResult::Removed, $this->cart->setQuantity('violon', 0));
        self::assertSame(['harpe' => 1], $this->session->get('cart'));
        self::assertSame(CartResult::Removed, $this->cart->setQuantity('harpe', -4));
        self::assertNull($this->session->get('cart'), 'Un panier vide supprime la clé de session.');
    }

    public function testSetQuantityAuDelaDuStockEstPlafonnee(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 1);

        self::assertSame(CartResult::Capped, $this->cart->setQuantity('violon', 99));
        self::assertSame(['violon' => 5], $this->session->get('cart'));
    }

    public function testSetQuantitySurProduitDevenuIndisponibleRetireLaLigne(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 1);
        $this->modifier('violon', static fn (Product $p) => $p->setIsPublished(false));

        self::assertSame(CartResult::Ignored, $this->cart->setQuantity('violon', 2));
        self::assertNull($this->session->get('cart'));
    }

    public function testSetQuantitySurProduitEpuiseRenvoieOutOfStock(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 1);
        $this->modifier('violon', static fn (Product $p) => $p->setStock(0));

        self::assertSame(CartResult::OutOfStock, $this->cart->setQuantity('violon', 2));
        self::assertNull($this->session->get('cart'), 'La ligne d\'un produit épuisé est retirée.');
    }

    public function testRemoveRetireUneLigneSeulement(): void
    {
        $this->produit('violon');
        $this->produit('harpe');
        $this->cart->add('violon', 2);
        $this->cart->add('harpe', 1);

        $this->cart->remove('violon');
        $this->cart->remove('absent');

        self::assertSame(['harpe' => 1], $this->session->get('cart'));
    }

    public function testClearVideLePanier(): void
    {
        $this->produit('violon');
        $this->cart->add('violon', 2);

        $this->cart->clear();

        self::assertNull($this->session->get('cart'));
        self::assertSame(0, $this->cart->count());
        self::assertSame([], $this->cart->getLines());
    }

    public function testCountEstLaSommeDesQuantites(): void
    {
        $this->produit('violon');
        $this->produit('harpe');
        $this->cart->add('violon', 2);
        $this->cart->add('harpe', 3);

        self::assertSame(5, $this->cart->count());
    }

    public function testGetLinesRespecteLOrdreDAjout(): void
    {
        foreach (['zither', 'alto', 'mandoline'] as $slug) {
            $this->produit($slug);
        }
        $this->cart->add('zither');
        $this->cart->add('alto', 2);
        $this->cart->add('mandoline', 3);
        $this->em()->clear();

        $lines = $this->cart->getLines();

        self::assertSame(['zither', 'alto', 'mandoline'], array_map(static fn ($l) => $l->product->getSlug(), $lines), 'Ordre d\'ajout conservé, pas l\'ordre alphabétique.');
        self::assertSame([1, 2, 3], array_map(static fn ($l) => $l->quantity, $lines));
        self::assertSame([], $this->cart->getAdjustments(), 'Aucun ajustement attendu.');
    }

    public function testGetLinesChargeLesProduitsEnUneSeuleRequete(): void
    {
        foreach (['a-un', 'b-deux', 'c-trois', 'd-quatre'] as $slug) {
            $this->produit($slug);
            $this->cart->add($slug);
        }
        $this->em()->clear();

        // Le profiler Doctrine n'est pas exploitable ici : on compte les requêtes via le compteur serveur.
        $connection = $this->connection();
        $avant = $this->compterRequetes($connection);
        $this->cart->getLines();
        $apres = $this->compterRequetes($connection);

        self::assertNotNull($avant);
        // Le SHOW STATUS de la seconde mesure compte lui-même pour 1 : on le retranche.
        self::assertSame(1, $apres - $avant - 1, 'Les produits doivent être chargés par une seule requête.');
    }

    private function compterRequetes(\Doctrine\DBAL\Connection $connection): ?int
    {
        // Sur MariaDB, Questions compte les requêtes du client (SHOW STATUS lui-même incrémente de 1 : constant).
        $row = $connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'");

        return false === $row ? null : (int) $row['Value'];
    }

    public function testLigneRetireeQuandProduitDepublie(): void
    {
        $this->produit('violon', 5);
        $this->produit('harpe', 5);
        $this->cart->add('violon', 2);
        $this->cart->add('harpe', 1);
        $this->modifier('violon', static fn (Product $p) => $p->setIsPublished(false));

        $lines = $this->cart->getLines();

        self::assertCount(1, $lines);
        self::assertSame(['harpe' => 1], $this->session->get('cart'), 'La session est nettoyée.');
        self::assertSame(['Un article n\'est plus disponible et a été retiré de votre panier (violon).'], $this->cart->getAdjustments());
    }

    public function testLigneRetireeQuandProduitSupprime(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 2);
        $em = $this->em();
        $produit = $em->getRepository(Product::class)->find('violon');
        self::assertNotNull($produit, 'Le produit à supprimer doit exister.');
        $em->remove($produit);
        $em->flush();
        $em->clear();

        self::assertSame([], $this->cart->getLines());
        self::assertNull($this->session->get('cart'));
        self::assertSame(['Un article n\'est plus disponible et a été retiré de votre panier (violon).'], $this->cart->getAdjustments());
    }

    public function testLigneRetireeQuandStockTombeAZero(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 2);
        $this->modifier('violon', static fn (Product $p) => $p->setStock(0));

        self::assertSame([], $this->cart->getLines());
        self::assertNull($this->session->get('cart'));
        self::assertSame(['« Produit violon » est épuisé et a été retiré de votre panier.'], $this->cart->getAdjustments());
    }

    public function testQuantiteRamenieeQuandLeStockBaisse(): void
    {
        $this->produit('violon', 5);
        $this->cart->add('violon', 5);
        $this->modifier('violon', static fn (Product $p) => $p->setStock(2));

        $lines = $this->cart->getLines();

        self::assertSame(2, $lines[0]->quantity);
        self::assertSame(['violon' => 2], $this->session->get('cart'), 'La quantité est corrigée en session.');
        self::assertSame(['La quantité de « Produit violon » a été ramenée au stock disponible (2).'], $this->cart->getAdjustments());
    }

    public function testSessionCorrompueValeurNonTableauEstIgnoree(): void
    {
        $this->session->set('cart', 'n\'importe quoi');

        self::assertSame(0, $this->cart->count());
        self::assertSame([], $this->cart->getLines());
    }

    public function testSessionCorrompueQuantitesInvalidesSontIgnorees(): void
    {
        $this->produit('violon', 5);
        $this->produit('harpe', 5);
        $this->session->set('cart', [
            'violon' => '3',
            'harpe' => 2,
            'alto' => -1,
            'cor' => 0,
            'luth' => 1.5,
            'oud' => null,
            'tuba' => [1],
        ]);

        self::assertSame(2, $this->cart->count(), 'Seule la quantité entière positive est retenue.');
        $lines = $this->cart->getLines();
        self::assertCount(1, $lines);
        self::assertSame('harpe', $lines[0]->product->getSlug());
        // Les entrées invalides restent en session tant que le panier n'est pas réécrit : elles sont simplement ignorées.
    }

    public function testSlugPurementNumeriqueFonctionne(): void
    {
        $this->produit('123', 5);

        self::assertSame(CartResult::Done, $this->cart->add('123', 2));
        self::assertSame(2, $this->cart->count());
        $this->em()->clear();

        $lines = $this->cart->getLines();

        self::assertCount(1, $lines, 'Un slug numérique (clé convertie en int par PHP) doit rester dans le panier.');
        self::assertSame('123', $lines[0]->product->getSlug());
        self::assertSame(2, $lines[0]->quantity);
        self::assertSame(CartResult::Done, $this->cart->setQuantity('123', 3));
        $this->cart->remove('123');
        self::assertSame(0, $this->cart->count());
    }

    public function testTotauxDuPanierEnCentimes(): void
    {
        $this->produit('violon', 10, 1999, 2100);
        $this->produit('harpe', 10, 1000, 600);
        $this->cart->add('violon', 3);
        $this->cart->add('harpe', 2);
        $this->em()->clear();

        $totals = $this->cart->getTotals();

        self::assertSame(7997, $totals->totalExclVatInCents);
        self::assertSame(1259 + 120, $totals->vatInCents);
        self::assertSame(7997 + 1379, $totals->totalInclVatInCents);
        self::assertSame(5, $totals->itemCount);
    }
}
