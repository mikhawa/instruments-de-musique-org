<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dto\PlaceOrderPayload;
use App\Entity\Address;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Order\CheckoutHandler;
use App\Order\Exception\AddressNotFoundException;
use App\Order\Exception\CartChangedException;
use App\Order\Exception\PriceChangedException;
use App\Service\CartService;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * CheckoutHandler de bout en bout (hors HTTP) : session simulée poussée dans le vrai RequestStack du conteneur.
 */
final class CheckoutHandlerTest extends IntegrationTestCase
{
    private User $user;
    private Address $adresse;

    protected function setUp(): void
    {
        parent::setUp();
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        self::getContainer()->get(RequestStack::class)->push($request);

        $this->assurerZoneDePort(['BE'], 990);
        $this->user = UserFactory::createOne();
        $this->adresse = AddressFactory::createOne(['user' => $this->user]);
    }

    private function handler(): CheckoutHandler
    {
        return self::getContainer()->get(CheckoutHandler::class);
    }

    private function panier(): CartService
    {
        return self::getContainer()->get(CartService::class);
    }

    private function produitDansLePanier(int $quantite = 2, int $stock = 10, int $prix = 1999, int $taux = 2100): Product
    {
        $produit = ProductFactory::createOne(['priceExclVatInCents' => $prix, 'vatRateBasisPoints' => $taux, 'stock' => $stock]);
        $this->panier()->add((string) $produit->getSlug(), $quantite);

        return $produit;
    }

    private function payload(?string $facturation = null, ?int $attendu = null): PlaceOrderPayload
    {
        $livraison = $this->adresse->getId()->toRfc4122();

        return new PlaceOrderPayload(
            $livraison,
            $facturation,
            $attendu ?? $this->handler()->preview($this->user, $livraison, $facturation)->order->getTotalInclVatInCents(),
        );
    }

    private function nombreDeCommandes(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    private function dernierNumero(): int
    {
        return (int) $this->connection()->fetchOne('SELECT COALESCE(MAX(last_number), 0) FROM order_sequence');
    }

    public function testLaCommandeEstCreeeEtRelueEnBase(): void
    {
        $this->produitDansLePanier(2, 10, 1999, 2100);

        $order = $this->handler()->placeOrder($this->user, $this->payload());

        $id = $order->getId();
        $this->em()->clear();
        $relue = $this->em()->find(Order::class, $id);
        self::assertInstanceOf(Order::class, $relue);
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertNotNull($relue->getReference());
        self::assertCount(1, $relue->getItems());
        $ligne = $relue->getItems()->first();
        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertSame(3998, $ligne->getLineTotalExclVatInCents());
        self::assertSame(990, $relue->getShippingExclVatInCents());
        self::assertCount(1, $relue->getShippingVatShares(), 'Une part de TVA du port par taux.');
        self::assertSame(3998 + 990, $relue->getTotalExclVatInCents());
        self::assertSame($relue->getTotalExclVatInCents() + $relue->getTotalVatInCents(), $relue->getTotalInclVatInCents());
    }

    public function testLePanierEstVideApresLeCommit(): void
    {
        $this->produitDansLePanier();

        $this->handler()->placeOrder($this->user, $this->payload());

        self::assertSame(0, $this->panier()->count());
    }

    public function testEchecDansLaTransactionNeLaisseNiCommandeNiTrouNiPanierVide(): void
    {
        $this->produitDansLePanier();
        $payload = $this->payload();
        $ecouteur = static function (): void {
            throw new \RuntimeException('Échec simulé après l\'attribution du numéro.');
        };
        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        // Priorité plus basse que OrderReferenceSubscriber (0) : le numéro a déjà été pris quand l'échec survient.
        $dispatcher->addListener('workflow.order_process.enter.pending_payment', $ecouteur, -10);

        try {
            $this->handler()->placeOrder($this->user, $payload);
            self::fail('L\'échec simulé devait remonter.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Échec simulé', $e->getMessage());
        } finally {
            $dispatcher->removeListener('workflow.order_process.enter.pending_payment', $ecouteur);
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Rollback : aucune commande.');
        self::assertSame(0, $this->dernierNumero(), 'Rollback : le numéro n\'est pas consommé (pas de trou).');
        self::assertSame(2, $this->panier()->count(), 'Le panier n\'est vidé qu\'après un commit réussi.');
    }

    public function testProduitEpuiseEntreApercuEtConfirmation(): void
    {
        $produit = $this->produitDansLePanier();
        $payload = $this->payload();
        $produit->setStock(0);
        $this->em()->flush();

        try {
            $this->handler()->placeOrder($this->user, $payload);
            self::fail('CartChangedException attendue.');
        } catch (CartChangedException) {
            self::assertSame(0, $this->nombreDeCommandes());
            self::assertSame(0, $this->dernierNumero());
            self::assertSame(0, $this->panier()->count(), 'Le panier est ajusté : la ligne épuisée est retirée.');
        }
    }

    public function testQuantiteSuperieureAuStock(): void
    {
        $produit = $this->produitDansLePanier(3, 5);
        $payload = $this->payload();
        $produit->setStock(1);
        $this->em()->flush();

        try {
            $this->handler()->placeOrder($this->user, $payload);
            self::fail('CartChangedException attendue.');
        } catch (CartChangedException) {
            self::assertSame(0, $this->nombreDeCommandes());
            self::assertSame(0, $this->dernierNumero());
            self::assertSame(1, $this->panier()->count(), 'La quantité est ramenée au stock.');
        }
    }

    public function testProduitDepublie(): void
    {
        $produit = $this->produitDansLePanier();
        $payload = $this->payload();
        $produit->setIsPublished(false);
        $this->em()->flush();

        try {
            $this->handler()->placeOrder($this->user, $payload);
            self::fail('CartChangedException attendue.');
        } catch (CartChangedException) {
            self::assertSame(0, $this->nombreDeCommandes());
            self::assertSame(0, $this->dernierNumero());
            self::assertSame(0, $this->panier()->count());
        }
    }

    public function testPrixModifieEntreApercuEtConfirmation(): void
    {
        $produit = $this->produitDansLePanier(1, 10, 1000);
        $payload = $this->payload();
        $produit->setPriceExclVatInCents(1500);
        $this->em()->flush();

        $this->expectException(PriceChangedException::class);
        try {
            $this->handler()->placeOrder($this->user, $payload);
        } finally {
            self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande si le montant affiché n\'est plus le bon.');
        }
    }

    public function testAdresseDUnAutreClient(): void
    {
        $this->produitDansLePanier();
        $etrangere = AddressFactory::createOne(['user' => UserFactory::createOne()]);

        $this->expectException(AddressNotFoundException::class);
        $this->handler()->placeOrder($this->user, new PlaceOrderPayload($etrangere->getId()->toRfc4122(), null, 1000));
    }

    public function testFacturationNulleEgaleLaLivraison(): void
    {
        $this->produitDansLePanier();

        $order = $this->handler()->placeOrder($this->user, $this->payload(null));

        self::assertEquals($order->getShippingAddress(), $order->getBillingAddress());
    }

    public function testFacturationDistinctePossible(): void
    {
        $this->produitDansLePanier();
        $facturation = AddressFactory::createOne(['user' => $this->user, 'city' => 'Namur']);

        $order = $this->handler()->placeOrder($this->user, $this->payload($facturation->getId()->toRfc4122()));

        self::assertSame('Namur', $order->getBillingAddress()->getCity());
        self::assertNotSame('Namur', $order->getShippingAddress()->getCity());
    }

    public function testUnChangementDePrixApresLaCommandeNeTouchePasLaLigne(): void
    {
        $produit = $this->produitDansLePanier(1, 10, 1999);
        $order = $this->handler()->placeOrder($this->user, $this->payload());
        $id = $order->getId();

        $produit->setPriceExclVatInCents(5000)->setName('Renommé');
        $this->em()->flush();
        $this->em()->clear();

        $ligne = $this->em()->find(Order::class, $id)?->getItems()->first();
        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertSame(1999, $ligne->getUnitPriceExclVatInCents(), 'Le snapshot garde le prix de l\'achat.');
        self::assertNotSame('Renommé', $ligne->getProductName());
    }
}
