<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Panier (étape 8) : pages et composants Live, avec la session partagée du client de test.
 */
final class CartFonctionnelTest extends WebTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = static::createClient();
    }

    private function produit(string $slug, int $stock = 10, int $prix = 1000, int $taux = 2100): void
    {
        ProductFactory::createOne(['slug' => $slug, 'name' => 'Produit '.$slug, 'stock' => $stock, 'priceExclVatInCents' => $prix, 'vatRateBasisPoints' => $taux]);
    }

    private function ajouter(string $slug, int $quantite = 1): void
    {
        $this->createLiveComponent('AddToCartButton', ['slug' => $slug, 'quantity' => $quantite], $this->client)->call('add');
    }

    public function testPanierVide(): void
    {
        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart', 'Votre panier est vide.');
        self::assertSelectorExists('a[href="/produits"]', 'Un lien vers la liste des produits est attendu.');
    }

    public function testCompteurDEnTetePresent(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorExists('a.cart-link', 'Le compteur de panier doit figurer dans l\'en-tête.');
        self::assertSelectorTextContains('a.cart-link', 'Panier (0)');
    }

    public function testBoutonAjoutSurFicheProduitEnStock(): void
    {
        $this->produit('violon', 5);

        $this->client->request('GET', '/produits/violon');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart [data-live-action-param="add"]:not([disabled])', 'Bouton d\'ajout actif attendu.');
        self::assertSelectorTextContains('.add-to-cart', 'Ajouter au panier');
    }

    public function testCatalogueRenvoieVersLaFicheSansBoutonAjout(): void
    {
        $this->produit('violon', 5);

        $this->client->request('GET', '/produits');

        self::assertSelectorTextContains('.product-card a[href="/produits/violon"].btn-secondary', 'Voir la fiche');
        self::assertSelectorNotExists('.add-to-cart', 'Aucun ajout au panier depuis les cartes du catalogue.');
    }

    public function testBoutonDesactiveSurProduitEpuise(): void
    {
        $this->produit('violon', 0);

        $this->client->request('GET', '/produits/violon');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.add-to-cart button[disabled]', 'Bouton désactivé attendu.');
        self::assertSelectorNotExists('.add-to-cart [data-live-action-param="add"]', 'Aucune action d\'ajout pour un produit épuisé.');
        self::assertSelectorTextContains('.add-to-cart', 'Épuisé');
    }

    public function testAjoutPuisRenduDuPanier(): void
    {
        $this->produit('violon', 5, 1000, 2100);

        $composant = $this->createLiveComponent('AddToCartButton', ['slug' => 'violon', 'quantity' => 2], $this->client)->call('add');
        $rendu = $composant->render();

        self::assertStringContainsString('Ajouté au panier.', (string) $rendu);
        self::assertNotNull($composant->getEmittedEvent($rendu, 'cart:updated'), 'L\'événement cart:updated doit être émis.');

        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-table', 'Produit violon');
        self::assertSelectorTextContains('.cart-qty', '2');
        self::assertSelectorTextContains('.cart-totals', '24,20');
    }

    public function testAjoutPlafonneAfficheUnMessage(): void
    {
        $this->produit('violon', 2);

        $rendu = $this->createLiveComponent('AddToCartButton', ['slug' => 'violon', 'quantity' => 9], $this->client)->call('add')->render();

        self::assertStringContainsString('Quantité plafonnée au stock disponible.', (string) $rendu);
    }

    public function testAjoutDUnSlugInconnuAfficheUneErreur(): void
    {
        $rendu = $this->createLiveComponent('AddToCartButton', ['slug' => 'inexistant'], $this->client)->call('add')->render();

        self::assertStringContainsString('Ce produit n&#039;est pas disponible.', (string) $rendu);
        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart', 'Votre panier est vide.');
    }

    public function testCompteurApresAjout(): void
    {
        $this->produit('violon', 5);
        $this->ajouter('violon', 3);

        $this->client->request('GET', '/');

        self::assertSelectorTextContains('a.cart-link', 'Panier (3)');
    }

    public function testModificationDeQuantite(): void
    {
        $this->produit('violon', 5);
        $this->ajouter('violon', 1);

        $panier = $this->createLiveComponent('CartLive', [], $this->client)->call('setQuantity', ['slug' => 'violon', 'quantity' => 4]);

        self::assertStringContainsString('<span class="cart-qty">4</span>', (string) $panier->render());
    }

    public function testModificationDeQuantitePlafonneeAuStock(): void
    {
        $this->produit('violon', 3);
        $this->ajouter('violon', 1);

        $rendu = (string) $this->createLiveComponent('CartLive', [], $this->client)->call('setQuantity', ['slug' => 'violon', 'quantity' => 50])->render();

        self::assertStringContainsString('<span class="cart-qty">3</span>', $rendu);
        self::assertStringContainsString('Quantité plafonnée au stock disponible.', $rendu);
    }

    public function testQuantiteZeroRetireLaLigne(): void
    {
        $this->produit('violon', 3);
        $this->ajouter('violon', 2);

        $rendu = (string) $this->createLiveComponent('CartLive', [], $this->client)->call('setQuantity', ['slug' => 'violon', 'quantity' => 0])->render();

        self::assertStringContainsString('Votre panier est vide.', $rendu);
    }

    public function testRetraitDUneLigne(): void
    {
        $this->produit('violon');
        $this->produit('harpe');
        $this->ajouter('violon');
        $this->ajouter('harpe');

        $rendu = (string) $this->createLiveComponent('CartLive', [], $this->client)->call('remove', ['slug' => 'violon'])->render();

        self::assertStringNotContainsString('Produit violon', $rendu);
        self::assertStringContainsString('Produit harpe', $rendu);
    }

    public function testViderLePanier(): void
    {
        $this->produit('violon');
        $this->produit('harpe');
        $this->ajouter('violon');
        $this->ajouter('harpe', 2);

        $composant = $this->createLiveComponent('CartLive', [], $this->client)->call('clear');

        self::assertStringContainsString('Votre panier est vide.', (string) $composant->render());
        $this->client->request('GET', '/');
        self::assertSelectorTextContains('a.cart-link', 'Panier (0)');
    }

    public function testLeSlugNEstPasModifiableDepuisLeClient(): void
    {
        $this->produit('violon', 5);
        $this->produit('harpe', 5);

        $composant = $this->createLiveComponent('AddToCartButton', ['slug' => 'violon'], $this->client);

        $this->expectException(\Throwable::class);
        $composant->set('slug', 'harpe');
    }

    public function testLeSlugNEstPasModifiableParLaRequeteLive(): void
    {
        $this->produit('violon', 5);
        $this->produit('harpe', 5);
        $composant = $this->createLiveComponent('AddToCartButton', ['slug' => 'violon'], $this->client);

        try {
            $composant->set('slug', 'harpe')->call('add');
        } catch (\Throwable) {
            // Refus attendu : la propriété n'est pas « writable ».
        }

        $this->client->request('GET', '/panier');
        self::assertStringNotContainsString('Produit harpe', (string) $this->client->getResponse()->getContent(), 'Le slug du composant ne doit pas pouvoir être remplacé côté client.');
    }

    public function testLienPasserCommandePresentSiLePanierNEstPasVide(): void
    {
        $this->produit('violon', 5);
        $this->ajouter('violon');

        $this->client->request('GET', '/panier');

        self::assertSelectorExists('.cart a[href="/commande"]', 'Le lien « Passer commande » est attendu.');
        self::assertSelectorTextContains('.cart a[href="/commande"]', 'Passer commande');
    }

    public function testLienPasserCommandeAbsentSiLePanierEstVide(): void
    {
        $this->client->request('GET', '/panier');

        self::assertSelectorNotExists('a[href="/commande"]', 'Pas de lien de commande avec un panier vide.');
    }
}
