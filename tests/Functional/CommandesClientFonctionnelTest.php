<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Cart\CartLine;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Order\OrderBuilder;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Tests\Support\CommandeWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Uid\Uuid;

/**
 * « Mes commandes » : liste, détail, refus en 404 pour la ressource d'un autre, accès admin, snapshot.
 */
final class CommandesClientFonctionnelTest extends CommandeWebTestCase
{
    public function testLaListeNeMontreQueSesCommandes(): void
    {
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $mienne = $this->passerCommande($moi);
        $etrangere = $this->passerCommande($autre);
        $this->connecter($moi);

        $this->client->request('GET', '/compte/commandes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table', (string) $mienne->getReference());
        self::assertStringNotContainsString((string) $etrangere->getReference(), (string) $this->client->getResponse()->getContent());
    }

    public function testDetailDeSaCommande(): void
    {
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Violon Amati', 'priceExclVatInCents' => 1999]);
        $order = $this->passerCommande($moi, OrderStatus::PendingPayment, $produit);
        $this->connecter($moi);

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', (string) $order->getReference());
        self::assertSelectorTextContains('.cart-table', 'Violon Amati');
        self::assertSelectorTextContains('.cart-table', '19,99', 'Prix unitaire HT figé de la ligne.');
        self::assertSelectorTextContains('.cart-totals', '49,88', 'Total HT : 39,98 de lignes + 9,90 de port.');
        self::assertSelectorTextContains('.cart-totals', number_format($order->getTotalInclVatInCents() / 100, 2, ',', ''), 'Le total TTC figé de la commande est affiché.');
    }

    public function testLeTableauDeTvaDuDetailVentileLignesEtPortParTauxFige(): void
    {
        $moi = UserFactory::createOne();
        $reduit = ProductFactory::createOne(['priceExclVatInCents' => 1999, 'vatRateBasisPoints' => 550, 'stock' => 10]);
        $normal = ProductFactory::createOne(['priceExclVatInCents' => 10000, 'vatRateBasisPoints' => 2100, 'stock' => 10]);
        $this->assurerZoneDePort();
        $adresse = AddressFactory::createOne(['user' => $moi]);
        $order = self::getContainer()->get(OrderBuilder::class)->build($moi, $adresse, $adresse, [new CartLine($reduit, 2), new CartLine($normal, 1)]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($order);
        self::getContainer()->get(OrderWorkflow::class)->transition($order, OrderTransition::Checkout);
        // Le produit change après l'achat : le récapitulatif reste celui de la commande.
        foreach ([$reduit, $normal] as $produit) {
            $em->find(Product::class, (string) $produit->getSlug())?->setVatRateBasisPoints(600)->setPriceExclVatInCents(1);
        }
        $em->flush();
        $this->connecter($moi);

        $crawler = $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        $tableau = $crawler->filterXPath('//h2[normalize-space()="Récapitulatif de la TVA"]/following-sibling::table[1]');
        $lignes = $tableau->filter('tbody tr')->each(
            static fn (Crawler $ligne): array => $ligne->filter('td')->each(static fn (Crawler $cellule): string => trim($cellule->text())),
        );
        // Port de 990 ventilé au prorata du HT (283 / 707), TVA arrondie par ligne : 220 + 16 et 2100 + 148.
        self::assertSame([
            ["5,5\u{00A0}%", "42,81\u{00A0}€", "2,36\u{00A0}€"],
            ["21\u{00A0}%", "107,07\u{00A0}€", "22,48\u{00A0}€"],
        ], $lignes, 'Une ligne par taux figé : taux au format « vat_rate », base HT et TVA en euros.');
        self::assertSelectorTextContains('.cart-totals', "174,72\u{00A0}€", 'Total TTC : 149,88 HT + 24,84 de TVA.');
    }

    public function testUneCommandeExpedieeAfficheDateTransporteurEtNumeroPuisPlusLeNumeroApresPurge(): void
    {
        $moi = UserFactory::createOne();
        $order = $this->passerCommande($moi, OrderStatus::Shipped);
        $numero = (string) $order->getTrackingNumber();
        $this->connecter($moi);

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Expédiée le '.$order->getShippedAt()?->format('d/m/Y'));
        self::assertSelectorTextContains('main', 'Colissimo');
        self::assertSelectorTextContains('main', $numero);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $order->anonymizeAddresses(new \DateTimeImmutable());
        $em->flush();
        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($numero, (string) $this->client->getResponse()->getContent());
    }

    public function testCommandeDUnAutreClientDonne404(): void
    {
        $order = $this->passerCommande();
        $this->connecter();

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUuidInexistantDonne404(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/commandes/'.Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnAdminPeutConsulterLaCommandeDUnClient(): void
    {
        $order = $this->passerCommande();
        $this->connecter(null, ['ROLE_ADMIN']);

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', (string) $order->getReference());
    }

    public function testLeDetailAfficheLeNomSnapshotMemeSiLeProduitEstSupprime(): void
    {
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Harpe celtique']);
        $order = $this->passerCommande($moi, OrderStatus::Paid, $produit);
        $slug = (string) $produit->getSlug();
        $this->connecter($moi);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->remove($em->find(Product::class, $slug) ?? self::fail('Produit introuvable.'));
        $em->flush();

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.cart-table', 'Harpe celtique');
    }

    public function testLeDetailAfficheLeNomSnapshotMemeSiLeProduitEstRenomme(): void
    {
        $moi = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Luth ancien']);
        $order = $this->passerCommande($moi, OrderStatus::PendingPayment, $produit);
        $this->connecter($moi);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->find(Product::class, (string) $produit->getSlug())?->setName('Nom totalement différent');
        $em->flush();

        $this->client->request('GET', '/compte/commandes/'.$order->getId()->toRfc4122());

        self::assertSelectorTextContains('.cart-table', 'Luth ancien');
        self::assertStringNotContainsString('Nom totalement différent', (string) $this->client->getResponse()->getContent());
    }
}
