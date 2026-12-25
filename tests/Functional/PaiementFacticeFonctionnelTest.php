<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Payment\Fake\FakePaymentGateway;
use App\Tests\Support\CommandeWebTestCase;
use App\Tests\Support\LitLesEmailsEnFile;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tunnel de paiement factice : page de paiement, passerelle simulée, scénarios, accès et CSRF (ADR 0004).
 */
final class PaiementFacticeFonctionnelTest extends CommandeWebTestCase
{
    use LitLesEmailsEnFile;

    /** Clé du limiteur utilisée par le test en cours : les compteurs vivent dans un cache sur disque et survivent au test. */
    private ?string $cleLimiteur = null;

    protected function tearDown(): void
    {
        if (null !== $this->cleLimiteur) {
            $this->limiteur()->create($this->cleLimiteur)->reset();
        }
        parent::tearDown();
    }

    private function urlPaiement(Order $order): string
    {
        return '/commande/'.$order->getId()->toRfc4122().'/paiement';
    }

    private function urlFactice(Order $order): string
    {
        return $this->urlPaiement($order).'-factice';
    }

    private function urlDetail(Order $order): string
    {
        return '/compte/commandes/'.$order->getId()->toRfc4122();
    }

    private function stock(Product $produit): int
    {
        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT stock FROM product WHERE slug = :s', ['s' => $produit->getSlug()]);
    }

    /**
     * Client connecté propriétaire d'une commande en attente de paiement sur un produit à 1999 HT.
     *
     * @return array{User, Order, Product}
     */
    private function clientEtCommande(int $stock = 10, int $quantite = 2): array
    {
        $produit = ProductFactory::createOne(['priceExclVatInCents' => 1999, 'stock' => $stock]);
        $proprietaire = UserFactory::createOne();
        $order = $this->passerCommande($proprietaire, OrderStatus::PendingPayment, $produit, $quantite);
        $this->connecter($proprietaire);

        return [$proprietaire, $order, $produit];
    }

    private function jetonFactice(Order $order): string
    {
        $crawler = $this->client->request('GET', $this->urlFactice($order));

        return (string) $crawler->filter('form input[name="_token"]')->attr('value');
    }

    private function payer(Order $order, string $scenario): void
    {
        $jeton = $this->jetonFactice($order);
        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => $scenario]);
    }

    public function testParcoursCompletDeLaPageDePaiementAlaPasserelleFactice(): void
    {
        [, $order] = $this->clientEtCommande();

        $crawler = $this->client->request('GET', $this->urlPaiement($order));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-totals', '60,36', 'TTC de la commande : 48,38 de lignes + 11,98 de port.');
        $jeton = (string) $crawler->filter('form[action$="/paiement"] input[name="_token"]')->attr('value');

        $this->client->request('POST', $this->urlPaiement($order), ['_token' => $jeton]);
        self::assertResponseStatusCodeSame(303);
        self::assertStringContainsString($this->urlFactice($order), (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->request('GET', $this->urlFactice($order));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'aucun débit réel', 'Bandeau de simulation toujours affiché.');
        self::assertSelectorCount(3, 'form button[name="scenario"]');
        self::assertSelectorTextContains('.cart-totals', '60,36');
    }

    public function testSuccesPayeLaCommandeDecrementeLeStockEtMetUnEmailEnFile(): void
    {
        [$client, $order, $produit] = $this->clientEtCommande(10, 2);

        $this->payer($order, 'succes');

        self::assertResponseRedirects($this->urlDetail($order));
        self::assertSame(1, $this->nombreDEmailsEnFile());
        $email = $this->emailsEnFile()[0];
        self::assertSame($client->getEmail(), $email->getTo()[0]->getAddress());
        self::assertStringContainsString((string) $order->getReference(), (string) $email->getSubject());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Paiement accepté');
        self::assertSelectorTextContains('body', 'réf. FAKE-', 'Le détail affiche la référence de paiement.');
        $relue = $this->relireCommande($order->getId());
        self::assertSame(OrderStatus::Paid, $relue->getStatus());
        self::assertSame('fake', $relue->getPaymentGateway());
        self::assertNotNull($relue->getPaidAt());
        self::assertSame(8, $this->stock($produit));
    }

    public function testEchecRamenePageDePaiementAvecUnFlashEtSansRienChanger(): void
    {
        [, $order, $produit] = $this->clientEtCommande();

        $this->payer($order, 'echec');

        self::assertResponseRedirects($this->urlPaiement($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'fonds insuffisants');
        self::assertSelectorExists('form[action$="/paiement"] button', 'Le client peut réessayer.');
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testAbandonAnnuleLaCommandeSansEmailNiStock(): void
    {
        [, $order, $produit] = $this->clientEtCommande();

        $this->payer($order, 'abandon');

        self::assertResponseRedirects($this->urlDetail($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'abandonné');
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testDoubleClicSurSuccesNeDebiteQuUneFois(): void
    {
        [, $order, $produit] = $this->clientEtCommande(10, 2);
        $jeton = $this->jetonFactice($order);

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);
        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);

        self::assertResponseRedirects($this->urlDetail($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'déjà payée');
        self::assertSame(8, $this->stock($produit), 'Stock débité une seule fois.');
        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Un seul email.');
    }

    public function testDernierExemplaireLeSecondClientVoitSaCommandeAnnuleeAvecLesMessages(): void
    {
        $produit = ProductFactory::createOne(['name' => 'Violon rare', 'priceExclVatInCents' => 1999, 'stock' => 1]);
        $premier = UserFactory::createOne();
        $second = UserFactory::createOne();
        $commandePremier = $this->passerCommande($premier, OrderStatus::PendingPayment, $produit, 1);
        $commandeSecond = $this->passerCommande($second, OrderStatus::PendingPayment, $produit, 1);

        $this->connecter($premier);
        $this->payer($commandePremier, 'succes');
        self::assertSame(OrderStatus::Paid, $this->relireCommande($commandePremier->getId())->getStatus());

        $this->client->request('GET', '/deconnexion');
        $this->client->getCookieJar()->clear();
        $this->connecter($second);
        $this->payer($commandeSecond, 'succes');

        self::assertResponseRedirects($this->urlDetail($commandeSecond));
        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Aucun email pour la commande annulée : seul celui du premier client.');
        $crawler = $this->client->followRedirect();
        $alertes = $crawler->filter('.alert')->each(static fn ($noeud): string => $noeud->text());
        $texte = implode(' | ', $alertes);
        self::assertStringContainsString('Violon rare', $texte, 'Le nom du produit en rupture est indiqué.');
        self::assertStringContainsString('a été annulée', $texte);
        self::assertStringContainsString((string) $commandeSecond->getReference(), $texte);
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($commandeSecond->getId())->getStatus());
        self::assertSame(0, $this->stock($produit));
        self::assertSelectorNotExists('form[action$="/annuler"]', 'Plus de bouton « Annuler ».');
        self::assertSelectorNotExists('a[href$="/paiement"]', 'Plus de lien « Payer ».');

        $this->client->request('GET', $this->urlPaiement($commandeSecond));
        self::assertResponseRedirects($this->urlDetail($commandeSecond));
        $this->client->request('GET', $this->urlFactice($commandeSecond));
        self::assertResponseRedirects($this->urlDetail($commandeSecond));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'ne peut plus être payée');
    }

    public function testLAlerteDeStockEstNonBloquanteEtLePaiementAnnuleEnsuiteDOfficeLaCommande(): void
    {
        [, $order, $produit] = $this->clientEtCommande(10, 2);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE product SET stock = 0 WHERE slug = :s', ['s' => $produit->getSlug()]);

        $this->client->request('GET', $this->urlPaiement($order));
        self::assertResponseIsSuccessful('L\'alerte n\'empêche pas d\'afficher la page.');
        self::assertSelectorExists('.alert-warning li', 'Alerte de stock insuffisant.');
        self::assertSelectorExists('form[action$="/paiement"] button', 'Le bouton « Payer » reste disponible.');

        $this->payer($order, 'succes');

        self::assertResponseRedirects($this->urlDetail($order));
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testProduitDepublieEnStockLaVenteEstHonoree(): void
    {
        [, $order, $produit] = $this->clientEtCommande(10, 2);
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->executeStatement('UPDATE product SET is_published = 0 WHERE slug = :s', ['s' => $produit->getSlug()]);

        $this->payer($order, 'succes');

        self::assertSame(OrderStatus::Paid, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(8, $this->stock($produit));
    }

    public function testUnTiersRecoitUne404SurLesQuatreRoutes(): void
    {
        $order = $this->passerCommande();
        $this->connecter();
        $this->client->request('GET', '/compte');
        $jetonDemarrer = $this->jetonCsrfDeLaSession('paiement-demarrer-'.$order->getId());
        $jetonFactice = $this->jetonCsrfDeLaSession('paiement-factice-'.$order->getId());

        $this->client->request('GET', $this->urlPaiement($order));
        self::assertResponseStatusCodeSame(404, 'GET page de paiement.');
        $this->client->request('POST', $this->urlPaiement($order), ['_token' => $jetonDemarrer]);
        self::assertResponseStatusCodeSame(404, 'POST démarrer, malgré un jeton valide.');
        $this->client->request('GET', $this->urlFactice($order));
        self::assertResponseStatusCodeSame(404, 'GET passerelle factice.');
        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jetonFactice, 'scenario' => 'succes']);
        self::assertResponseStatusCodeSame(404, 'POST passerelle factice, malgré un jeton valide.');

        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testUnAdministrateurRecoitUne404CarLePaiementEstReserveAuProprietaire(): void
    {
        $order = $this->passerCommande();
        $this->connecter(null, ['ROLE_ADMIN']);

        $this->client->request('GET', $this->urlPaiement($order));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', $this->urlFactice($order));
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $this->urlFactice($order), ['_token' => $this->jetonCsrfDeLaSession('paiement-factice-'.$order->getId()), 'scenario' => 'succes']);
        self::assertResponseStatusCodeSame(404);

        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $order = $this->passerCommande();

        $requetes = [
            ['GET', $this->urlPaiement($order)],
            ['POST', $this->urlPaiement($order)],
            ['GET', $this->urlFactice($order)],
            ['POST', $this->urlFactice($order)],
        ];
        foreach ($requetes as [$methode, $url]) {
            $this->client->request($methode, $url);
            self::assertResponseRedirects('/connexion', null, sprintf('%s %s', $methode, $url));
        }
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    public function testJetonAbsentOuInvalideDonne403SurLesDeuxPost(): void
    {
        [, $order, $produit] = $this->clientEtCommande();

        $this->client->request('POST', $this->urlFactice($order), ['scenario' => 'succes']);
        self::assertResponseStatusCodeSame(403, 'Passerelle : sans jeton.');
        $this->client->request('POST', $this->urlFactice($order), ['_token' => 'invalide', 'scenario' => 'succes']);
        self::assertResponseStatusCodeSame(403, 'Passerelle : jeton invalide.');
        $this->client->request('POST', $this->urlPaiement($order));
        self::assertResponseStatusCodeSame(403, 'Démarrage : sans jeton.');
        $this->client->request('POST', $this->urlPaiement($order), ['_token' => 'invalide']);
        self::assertResponseStatusCodeSame(403, 'Démarrage : jeton invalide.');

        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
    }

    public function testUnJetonDUneAutreCommandeNEstPasAccepte(): void
    {
        [, $order] = $this->clientEtCommande();
        $this->client->request('GET', '/compte');
        $jetonAutre = $this->jetonCsrfDeLaSession('paiement-factice-autre-commande');

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jetonAutre, 'scenario' => 'succes']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function chargesInvalides(): iterable
    {
        yield 'scénario inconnu' => [['scenario' => 'inconnu']];
        yield 'scénario absent' => [[]];
        yield 'scénario vide' => [['scenario' => '']];
    }

    /**
     * @param array<string, string> $charge
     */
    #[DataProvider('chargesInvalides')]
    public function testUnScenarioInvalideDonne422SansRienChanger(array $charge): void
    {
        [, $order, $produit] = $this->clientEtCommande();
        $jeton = $this->jetonFactice($order);

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton] + $charge);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testLesPagesDUneCommandeDejaPayeeRedirigentVersLeDetail(): void
    {
        $proprietaire = UserFactory::createOne();
        $order = $this->passerCommande($proprietaire, OrderStatus::Paid);
        $this->connecter($proprietaire);

        $this->client->request('GET', $this->urlFactice($order));
        self::assertResponseRedirects($this->urlDetail($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'déjà payée');
        $this->client->request('GET', $this->urlPaiement($order));
        self::assertResponseRedirects($this->urlDetail($order));
    }

    public function testPostSuccesForceSurCommandePayeeOuAnnuleeNeChangeRien(): void
    {
        $proprietaire = UserFactory::createOne();
        $payee = $this->passerCommande($proprietaire, OrderStatus::Paid);
        $annulee = $this->passerCommande($proprietaire, OrderStatus::Cancelled);
        $this->connecter($proprietaire);
        $this->client->request('GET', '/compte');
        $emails = $this->nombreDEmailsEnFile();
        $referencePayee = $payee->getPaymentReference();

        $this->client->request('POST', $this->urlFactice($payee), ['_token' => $this->jetonCsrfDeLaSession('paiement-factice-'.$payee->getId()), 'scenario' => 'succes']);
        self::assertResponseRedirects($this->urlDetail($payee));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'déjà payée');

        $this->client->request('POST', $this->urlFactice($annulee), ['_token' => $this->jetonCsrfDeLaSession('paiement-factice-'.$annulee->getId()), 'scenario' => 'succes']);
        self::assertResponseRedirects($this->urlDetail($annulee));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'ne peut plus être payée');

        self::assertSame($referencePayee, $this->relireCommande($payee->getId())->getPaymentReference());
        self::assertSame(OrderStatus::Cancelled, $this->relireCommande($annulee->getId())->getStatus());
        self::assertSame($emails, $this->nombreDEmailsEnFile());
    }

    public function testAdressesAnonymiseesPuisPostSuccesAfficheQueLaCommandeNePeutPlusEtrePayee(): void
    {
        [, $order, $produit] = $this->clientEtCommande();
        $jeton = $this->jetonFactice($order);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->find(Order::class, $order->getId())?->anonymizeAddresses(new \DateTimeImmutable());
        $em->flush();
        $em->clear();

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);

        self::assertResponseRedirects($this->urlDetail($order));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'ne peut plus être payée');
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testLeBoutonPayerSeulementSurUneCommandeEnAttente(): void
    {
        $proprietaire = UserFactory::createOne();
        $attente = $this->passerCommande($proprietaire, OrderStatus::PendingPayment);
        $payee = $this->passerCommande($proprietaire, OrderStatus::Paid);
        $this->connecter($proprietaire);

        $this->client->request('GET', $this->urlDetail($attente));
        self::assertSelectorExists('a[href$="/paiement"]', 'Lien « Payer » sur une commande en attente.');
        $this->client->request('GET', $this->urlDetail($payee));
        self::assertSelectorNotExists('a[href$="/paiement"]', 'Pas de lien « Payer » sur une commande payée.');
        self::assertSelectorTextContains('body', 'Payée le');
        self::assertSelectorTextContains('body', (string) $payee->getPaymentReference());
    }

    // --- Correctifs de l'audit : H1 (garde production), B1 (bandeau), M1 (hôte), M3 (limiteur) ---

    public function testLaPageDePaiementAfficheLeBandeauDeSimulation(): void
    {
        [, $order] = $this->clientEtCommande();

        $this->client->request('GET', $this->urlPaiement($order));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert-warning', 'aucun débit réel', 'Bandeau de simulation sur la page de paiement (passerelle factice).');
        self::assertSelectorCount(1, '.checkout-steps [aria-current="step"]', 'Une seule étape courante.');
        self::assertSelectorTextContains('.checkout-steps [aria-current="step"]', 'Paiement', 'L\'étape courante est le paiement.');
    }

    /**
     * Remplace la passerelle factice par une instance qui se croit en production sans autorisation.
     */
    private function simulerProductionNonAutorisee(): void
    {
        $this->client->disableReboot();
        $passerelle = new FakePaymentGateway(self::getContainer()->get(UrlGeneratorInterface::class), 'prod', false);
        self::getContainer()->set(FakePaymentGateway::class, $passerelle);
    }

    public function testEnProductionNonAutoriseeLaPasserelleFactice503SansRienChanger(): void
    {
        [, $order, $produit] = $this->clientEtCommande();
        $this->simulerProductionNonAutorisee();
        $this->client->request('GET', '/compte');
        $jeton = $this->jetonCsrfDeLaSession('paiement-factice-'.$order->getId());

        $this->client->request('GET', $this->urlFactice($order));
        self::assertResponseStatusCodeSame(503, 'GET de la passerelle factice.');
        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);
        self::assertResponseStatusCodeSame(503, 'POST de la passerelle factice.');
        $this->client->request('POST', $this->urlPaiement($order), ['_token' => $this->jetonCsrfDeLaSession('paiement-demarrer-'.$order->getId())]);
        self::assertResponseStatusCodeSame(503, 'Démarrage du paiement via start().');

        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testDemarrerLePaiementRedirigeVersUnCheminRelatifMemeAvecUnHoteForge(): void
    {
        [, $order] = $this->clientEtCommande();
        $crawler = $this->client->request('GET', $this->urlPaiement($order));
        $jeton = (string) $crawler->filter('form[action$="/paiement"] input[name="_token"]')->attr('value');
        $this->client->setServerParameter('HTTP_HOST', 'pirate.example');

        $this->client->request('POST', $this->urlPaiement($order), ['_token' => $jeton]);

        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('/commande/', $location, 'Chemin absolu sans hôte (ABSOLUTE_PATH).');
        self::assertStringNotContainsString('pirate.example', $location);
    }

    public function testLeLienDeLEmailVientDeDefaultUriMemeAvecUnHoteForge(): void
    {
        [, $order] = $this->clientEtCommande();
        $jeton = $this->jetonFactice($order);
        $this->client->setServerParameter('HTTP_HOST', 'pirate.example');

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);

        self::assertSame(1, $this->nombreDEmailsEnFile(), 'Le paiement a abouti malgré l\'hôte forgé.');
        $lien = $this->emailsEnFile()[0]->getContext()['orderUrl'];
        self::assertIsString($lien);
        self::assertStringStartsWith('http://localhost:8000/compte/commandes/', $lien, 'Le lien part de DEFAULT_URI.');
        self::assertStringNotContainsString('pirate.example', $lien);
    }

    private function limiteur(): RateLimiterFactoryInterface
    {
        $limiteur = self::getContainer()->get('limiter.paiement_factice');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiteur);

        return $limiteur;
    }

    /**
     * Épuise le quota du limiteur pour une clé (limite de test : 1000), plutôt que d'envoyer 1000 requêtes.
     */
    private function epuiserLimiteur(RateLimiterFactoryInterface $limiteur, string $cle): void
    {
        $limiteur->create($cle)->consume(1000);
    }

    private function jetonsRestants(RateLimiterFactoryInterface $limiteur, string $cle): int
    {
        return $limiteur->create($cle)->consume(0)->getRemainingTokens();
    }

    public function testLeQuotaEpuiseDonne429AvecRetryAfterSansRienChanger(): void
    {
        [$proprietaire, $order, $produit] = $this->clientEtCommande();
        $this->cleLimiteur = (string) $proprietaire->getId();
        $jeton = $this->jetonFactice($order);
        $this->epuiserLimiteur($this->limiteur(), $this->cleLimiteur);

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);

        self::assertResponseStatusCodeSame(429);
        $retryAfter = $this->client->getResponse()->headers->get('Retry-After');
        self::assertNotNull($retryAfter, 'En-tête Retry-After attendu.');
        self::assertGreaterThanOrEqual(1, (int) $retryAfter);
        self::assertSame(OrderStatus::PendingPayment, $this->relireCommande($order->getId())->getStatus());
        self::assertSame(10, $this->stock($produit));
        self::assertSame(0, $this->nombreDEmailsEnFile());
    }

    public function testLeQuotaDUnUtilisateurNeBloquePasUnAutreUtilisateur(): void
    {
        [$bloque] = $this->clientEtCommande();
        $this->cleLimiteur = (string) $bloque->getId();
        $this->epuiserLimiteur($this->limiteur(), $this->cleLimiteur);
        $autre = UserFactory::createOne();
        $commandeAutre = $this->passerCommande($autre);
        $this->client->request('GET', '/deconnexion');
        $this->client->getCookieJar()->clear();
        $this->connecter($autre);

        $this->payer($commandeAutre, 'succes');

        self::assertResponseRedirects($this->urlDetail($commandeAutre));
        self::assertSame(OrderStatus::Paid, $this->relireCommande($commandeAutre->getId())->getStatus());
        $this->limiteur()->create((string) $autre->getId())->reset();
    }

    public function testUnTiersEtUnJetonInvalideNeConsommentAucunJeton(): void
    {
        $order = $this->passerCommande();
        $tiers = $this->connecter();
        $this->cleLimiteur = (string) $tiers->getId();
        $limiteur = $this->limiteur();
        $this->client->request('GET', '/compte');
        $jeton = $this->jetonCsrfDeLaSession('paiement-factice-'.$order->getId());
        self::assertSame(1000, $this->jetonsRestants($limiteur, $this->cleLimiteur), 'Quota intact au départ.');

        $this->client->request('POST', $this->urlFactice($order), ['_token' => $jeton, 'scenario' => 'succes']);
        self::assertResponseStatusCodeSame(404, 'Un tiers reçoit la 404 du voter.');
        self::assertSame(1000, $this->jetonsRestants($limiteur, $this->cleLimiteur), 'La 404 du tiers ne consomme aucun jeton.');

        [$proprietaire, $sienne] = $this->clientEtCommande();
        $this->cleLimiteur = (string) $proprietaire->getId();
        $this->client->request('POST', $this->urlFactice($sienne), ['_token' => 'invalide', 'scenario' => 'succes']);
        self::assertResponseStatusCodeSame(403, 'CSRF invalide.');
        self::assertSame(1000, $this->jetonsRestants($limiteur, $this->cleLimiteur), 'Le 403 CSRF ne consomme aucun jeton.');

        $this->payer($sienne, 'echec');
        self::assertSame(999, $this->jetonsRestants($limiteur, $this->cleLimiteur), 'Contrôle positif : une soumission valide consomme un jeton.');
        $limiteur->create((string) $tiers->getId())->reset();
    }
}
