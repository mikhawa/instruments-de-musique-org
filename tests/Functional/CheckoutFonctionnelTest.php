<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Tests\Support\CommandeWebTestCase;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Tunnel de commande : adresses, récapitulatif, confirmation (ADR 0003).
 */
final class CheckoutFonctionnelTest extends CommandeWebTestCase
{
    /** Clé du limiteur « commande » du test en cours : le compteur vit dans un cache sur disque et survit au test. */
    private ?string $cleLimiteur = null;

    protected function tearDown(): void
    {
        if (null !== $this->cleLimiteur) {
            $this->limiteur()->create($this->cleLimiteur)->reset();
        }
        parent::tearDown();
    }

    private function limiteur(): RateLimiterFactoryInterface
    {
        $limiteur = self::getContainer()->get('limiter.commande');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiteur);

        return $limiteur;
    }

    /**
     * Client connecté avec une adresse belge et deux exemplaires d'un produit à 1000 HT (21 %) dans le panier.
     *
     * @return array{string, string} identifiant de l'adresse, slug du produit
     */
    private function preparerPanier(): array
    {
        $this->assurerZoneDePort(['BE'], 990);
        $user = $this->connecter();
        $this->cleLimiteur = (string) $user->getId();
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
        self::assertSelectorTextContains('.checkout-steps [aria-current="step"]', 'Adresses');
        self::assertSelectorCount(1, '.checkout-steps [aria-current="step"]');
        // Les trois libellés restent dans le DOM (masqués visuellement sous 768 px, jamais retirés).
        self::assertSelectorCount(3, '.checkout-steps .checkout-step-label');
        $this->client->submitForm('Voir le récapitulatif', [], 'GET');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.checkout-steps [aria-current="step"]', 'Récapitulatif');
        self::assertStringContainsString('shipping='.$adresse, (string) $this->client->getRequest()->getUri());

        // 24,20 de lignes + 9,90 de port HT + 2,08 de TVA sur le port (arrondi au demi supérieur) = 36,18.
        self::assertSelectorTextContains('.cart-totals', '36,18', 'Récapitulatif : TTC du panier + port TTC.');
        // Non-régression : le taux (2100 points de base) était affiché brut sur le récapitulatif.
        self::assertSelectorTextSame('.cart-table tbody td[data-label="TVA"]', "21\u{00A0}%", 'Le taux de TVA est affiché par « vat_rate ».');

        $this->client->submitForm('Confirmer la commande');

        self::assertResponseStatusCodeSame(302);
        self::assertMatchesRegularExpression('#^/commande/[0-9a-f-]{36}/paiement$#', (string) $this->client->getResponse()->headers->get('Location'));
        $id = Uuid::fromString(substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/commande/'), 36));
        $order = $this->relireCommande($id);
        self::assertSame(OrderStatus::PendingPayment, $order->getStatus());
        self::assertMatchesRegularExpression('/^CMD-\d{4}-\d{6}$/', (string) $order->getReference());
        self::assertSame(3618, $order->getTotalInclVatInCents());

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('a.cart-link', 'Panier (0)');
    }

    /**
     * Vraie 403 (CsrfProtectedTrait), et non une redirection vers /connexion comme avec #[IsCsrfTokenValid].
     */
    public function testPostSansJetonCsrfEstRefuseEn403(): void
    {
        [$adresse] = $this->preparerPanier();

        $this->client->request('POST', '/commande/confirmer', ['shipping' => $adresse, 'expectedTotalInclVatInCents' => 3618]);

        self::assertResponseStatusCodeSame(403, 'Sans jeton CSRF : vraie 403, pas une redirection vers la connexion.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    /**
     * Vraie 403 (CsrfProtectedTrait), et non une redirection vers /connexion comme avec #[IsCsrfTokenValid].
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

    /**
     * Quota épuisé (limite de test : 1000, consommée d'un coup) : 429 avec Retry-After, aucune commande créée.
     */
    public function testQuotaEpuiseDonne429AvecRetryAfterSansCreerDeCommande(): void
    {
        [$adresse] = $this->preparerPanier();
        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $adresse]);
        $valeurs = $this->client->getCrawler()->selectButton('Confirmer la commande')->form()->getPhpValues();
        $this->limiteur()->create((string) $this->cleLimiteur)->consume(1000);

        $this->client->request('POST', '/commande/confirmer', $valeurs);

        self::assertResponseStatusCodeSame(429);
        $retryAfter = $this->client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter, 'En-tête Retry-After attendu.');
        self::assertGreaterThanOrEqual(1, (int) $retryAfter);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testLeQuotaDUnUtilisateurNeBloquePasUnAutre(): void
    {
        $this->preparerPanier();
        $this->limiteur()->create((string) $this->cleLimiteur)->consume(1000);
        $cleBloquee = $this->cleLimiteur;

        $this->client->request('GET', '/deconnexion');
        $this->client->getCookieJar()->clear();
        $autre = $this->connecter();
        $this->cleLimiteur = (string) $autre->getId();
        $adresseAutre = AddressFactory::createOne(['user' => $autre]);
        $this->ajouterAuPanier('violon-test', 2);
        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $adresseAutre->getId()->toRfc4122()]);
        $valeurs = $this->client->getCrawler()->selectButton('Confirmer la commande')->form()->getPhpValues();

        $this->client->request('POST', '/commande/confirmer', $valeurs);

        self::assertResponseStatusCodeSame(302, 'Un autre utilisateur n\'est pas limité.');
        self::assertSame(1, $this->nombreDeCommandes());
        $this->limiteur()->create((string) $cleBloquee)->reset();
    }

    public function testJetonCsrfInvalideNeConsommeAucunJetonDuLimiteur(): void
    {
        [$adresse] = $this->preparerPanier();

        $this->client->request('POST', '/commande/confirmer', ['shipping' => $adresse, 'expectedTotalInclVatInCents' => 3618, '_token' => 'jeton-invalide']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1000, $this->limiteur()->create((string) $this->cleLimiteur)->consume(0)->getRemainingTokens(), 'Le 403 CSRF ne consomme rien.');
    }

    public function testUneConfirmationValideConsommeUnJeton(): void
    {
        [$adresse] = $this->preparerPanier();
        $this->client->request('GET', '/commande/recapitulatif', ['shipping' => $adresse]);
        $valeurs = $this->client->getCrawler()->selectButton('Confirmer la commande')->form()->getPhpValues();

        $this->client->request('POST', '/commande/confirmer', $valeurs);

        self::assertResponseStatusCodeSame(302);
        self::assertSame(999, $this->limiteur()->create((string) $this->cleLimiteur)->consume(0)->getRemainingTokens(), 'Contrôle positif.');
    }
}
