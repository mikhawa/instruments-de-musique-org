<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Tests\Support\CommandeWebTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Tunnel de commande : adresses, récapitulatif, confirmation (ADR 0003).
 */
final class CheckoutFonctionnelTest extends CommandeWebTestCase
{
    /**
     * Client connecté avec une adresse belge et deux exemplaires d'un produit à 1000 HT (21 %) dans le panier.
     *
     * @return array{string, string} identifiant de l'adresse, slug du produit
     */
    private function preparerPanier(): array
    {
        $this->assurerZoneDePort(['BE'], 990);
        $user = $this->connecter();
        $adresse = AddressFactory::createOne(['user' => $user]);
        $produit = ProductFactory::createOne(['slug' => 'violon-test', 'name' => 'Violon test', 'priceExclVatInCents' => 1000, 'vatRateBasisPoints' => 2100, 'stock' => 5]);
        $this->ajouterAuPanier('violon-test', 2);

        return [$adresse->getId()->toRfc4122(), (string) $produit->getSlug()];
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/connexion');
    }

    public function testPanierVideRedirigeVersLePanier(): void
    {
        $this->connecter();

        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/panier');
    }

    public function testSansAdresseRedirigeVersLaCreationAvecRetour(): void
    {
        $this->connecter();
        ProductFactory::createOne(['slug' => 'violon-test']);
        $this->ajouterAuPanier('violon-test');

        $this->client->request('GET', '/commande');

        self::assertResponseRedirects('/compte/adresses/nouvelle?retour=commande');
    }

    public function testParcoursCompletJusquALaCommandeEnAttenteDePaiement(): void
    {
        [$adresse] = $this->preparerPanier();

        $this->client->request('GET', '/panier');
        self::assertSelectorTextContains('.cart-totals', '24,20', 'Panier : 2 x 1000 HT + 21 % = 24,20 TTC.');

        $this->client->request('GET', '/commande');
        self::assertResponseIsSuccessful();
        $this->client->submitForm('Voir le récapitulatif', [], 'GET');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('shipping='.$adresse, (string) $this->client->getRequest()->getUri());

        // 24,20 de lignes + 9,90 de port HT + 2,08 de TVA sur le port (arrondi au demi supérieur) = 36,18.
        self::assertSelectorTextContains('.cart-totals', '36,18', 'Récapitulatif : TTC du panier + port TTC.');

        $this->client->submitForm('Confirmer la commande');

        self::assertResponseStatusCodeSame(302);
        self::assertMatchesRegularExpression('#^/compte/commandes/[0-9a-f-]{36}$#', (string) $this->client->getResponse()->headers->get('Location'));
        $id = Uuid::fromString(substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/compte/commandes/')));
        $order = $this->relireCommande($id);
        self::assertSame(OrderStatus::PendingPayment, $order->getStatus());
        self::assertMatchesRegularExpression('/^CMD-\d{4}-\d{6}$/', (string) $order->getReference());
        self::assertSame(3618, $order->getTotalInclVatInCents());

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('a.cart-link', 'Panier (0)');
    }

    /**
     * BUG CONNU (en échec volontaire) : CheckoutController::place() utilise #[IsCsrfTokenValid], qui redirige vers
     * /connexion (302) au lieu de répondre 403 ; il faut CsrfProtectedTrait::denyUnlessCsrfValid().
     */
    public function testPostSansJetonCsrfEstRefuseEn403(): void
    {
        [$adresse] = $this->preparerPanier();

        $this->client->request('POST', '/commande/confirmer', ['shipping' => $adresse, 'expectedTotalInclVatInCents' => 3618]);

        self::assertResponseStatusCodeSame(403, 'Sans jeton CSRF : vraie 403, pas une redirection vers la connexion.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    /**
     * BUG CONNU (en échec volontaire) : CheckoutController::place() utilise #[IsCsrfTokenValid], qui redirige vers
     * /connexion (302) au lieu de répondre 403 ; il faut CsrfProtectedTrait::denyUnlessCsrfValid().
     */
    public function testPostAvecJetonCsrfInvalideEstRefuseEn403(): void
    {
        [$adresse] = $this->preparerPanier();

        $this->client->request('POST', '/commande/confirmer', ['shipping' => $adresse, 'expectedTotalInclVatInCents' => 3618, '_token' => 'jeton-invalide']);

        self::assertResponseStatusCodeSame(403, 'Jeton invalide : vraie 403, pas une redirection vers la connexion.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testTotalFalsifieRedirigeVersLeRecapitulatif(): void
    {
        [$adresse] = $this->preparerPanier();
        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $adresse]);

        $this->client->submitForm('Confirmer la commande', ['expectedTotalInclVatInCents' => '100']);

        self::assertResponseRedirects();
        self::assertStringContainsString('/commande/recapitulatif?', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertStringContainsString('shipping='.$adresse, (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'montant de votre commande a changé');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testAdresseDUnAutreClientDonne404(): void
    {
        $this->preparerPanier();
        $etrangere = AddressFactory::createOne();

        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $etrangere->getId()->toRfc4122()]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testUuidMalFormeDonne404(): void
    {
        $this->preparerPanier();

        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => 'pas-un-uuid']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testAdresseHorsZoneRedirigeVersLeChoixDesAdresses(): void
    {
        $this->preparerPanier();
        $horsZone = AddressFactory::createOne(['user' => $this->connecter(), 'countryCode' => 'JP']);

        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $horsZone->getId()->toRfc4122()]);

        self::assertResponseRedirects('/commande');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert-danger', 'Un message d\'erreur flash est attendu.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testDoublePostNeCreeQuUneCommande(): void
    {
        [$adresse] = $this->preparerPanier();
        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $adresse]);
        $formulaire = $this->client->getCrawler()->selectButton('Confirmer la commande')->form();
        $valeurs = $formulaire->getPhpValues();

        $this->client->request('POST', '/commande/confirmer', $valeurs);
        self::assertResponseStatusCodeSame(302);
        $this->client->request('POST', '/commande/confirmer', $valeurs);

        self::assertResponseRedirects('/panier', null, 'Le panier est vide : le rejeu est renvoyé vers le panier.');
        self::assertSame(1, $this->nombreDeCommandes(), 'Une seule commande doit exister.');
        self::assertInstanceOf(Order::class, self::getContainer()->get('doctrine')->getRepository(Order::class)->findOneBy([]));
    }
}
