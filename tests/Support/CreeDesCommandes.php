<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Cart\CartLine;
use App\Entity\Order;
use App\Entity\Product;
use App\Entity\ShippingRate;
use App\Entity\ShippingZone;
use App\Entity\ShippingZoneCountry;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\AddressFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Order\OrderBuilder;
use App\Order\OrderTransition;
use App\Order\OrderWorkflow;
use App\Payment\PaymentResult;
use App\Shipping\Carrier;
use App\Shipping\ShipmentDetails;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Création de commandes par le chemin réel (OrderBuilder puis OrderWorkflow), sans HTTP ni session.
 * Utilisable par les tests d'intégration et les tests fonctionnels (le conteneur doit être démarré).
 */
trait CreeDesCommandes
{
    /**
     * Zone de port couvrant les pays donnés (port HT de 990 centimes), sans toucher aux pays déjà couverts.
     *
     * @param list<string> $pays
     */
    protected function assurerZoneDePort(array $pays = ['BE', 'FR'], int $portHtEnCentimes = 990): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $manquants = array_filter($pays, static fn (string $code): bool => null === $em->find(ShippingZoneCountry::class, $code));
        if ([] === $manquants) {
            return;
        }

        $zone = (new ShippingZone())->setName('Zone de test '.implode('-', $manquants));
        foreach ($manquants as $code) {
            $zone->addCountry((new ShippingZoneCountry())->setCountryCode($code));
        }
        $zone->addRate((new ShippingRate())->setMinItemsTotalExclVatInCents(0)->setPriceExclVatInCents($portHtEnCentimes));
        $em->persist($zone);
        $em->flush();
    }

    /**
     * Passe une commande « comme le ferait le checkout » (une ligne de 2 produits à 1999 HT, livraison en Belgique)
     * puis la conduit à l'état voulu uniquement par les transitions du workflow.
     * Un état « cart » n'est pas atteignable par transition : la commande est alors simplement persistée.
     */
    protected function passerCommande(?User $user = null, OrderStatus $etat = OrderStatus::PendingPayment, ?Product $produit = null, int $quantite = 2): Order
    {
        $container = self::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $workflow = $container->get(OrderWorkflow::class);

        $this->assurerZoneDePort();
        $user ??= UserFactory::createOne();
        $adresse = AddressFactory::createOne(['user' => $user]);
        $produit ??= ProductFactory::createOne(['priceExclVatInCents' => 1999, 'stock' => 10]);

        $order = $container->get(OrderBuilder::class)->build($user, $adresse, $adresse, [new CartLine($produit, $quantite)]);
        $em->persist($order);

        $chemin = match ($etat) {
            OrderStatus::Cart => [],
            OrderStatus::PendingPayment => [OrderTransition::Checkout],
            OrderStatus::Paid => [OrderTransition::Checkout, OrderTransition::Pay],
            OrderStatus::Shipped => [OrderTransition::Checkout, OrderTransition::Pay, OrderTransition::Ship],
            OrderStatus::Cancelled => [OrderTransition::Checkout, OrderTransition::Cancel],
            OrderStatus::Refunded => [OrderTransition::Checkout, OrderTransition::Pay, OrderTransition::Refund],
        };
        if ([] === $chemin) {
            $em->flush();
        }
        foreach ($chemin as $transition) {
            $contexte = match ($transition) {
                OrderTransition::Pay => [PaymentResult::CONTEXT_KEY => PaymentResult::succeeded('fake', 'FAKE-TEST-'.new Ulid(), $order->getId(), $order->getTotalInclVatInCents(), 'EUR')],
                OrderTransition::Ship => [ShipmentDetails::CONTEXT_KEY => new ShipmentDetails(Carrier::Colissimo, 'TEST'.strtoupper(substr(bin2hex(random_bytes(6)), 0, 12)))],
                default => [],
            };
            $workflow->transition($order, $transition, $contexte);
        }

        return $order;
    }
}
