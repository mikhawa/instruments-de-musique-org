<?php

declare(strict_types=1);

namespace App\Order;

use App\Dto\PlaceOrderPayload;
use App\Entity\Address;
use App\Entity\Order;
use App\Entity\User;
use App\Order\Exception\AddressNotFoundException;
use App\Order\Exception\CartChangedException;
use App\Order\Exception\CheckoutException;
use App\Order\Exception\EmptyCartException;
use App\Order\Exception\PriceChangedException;
use App\Repository\AddressRepository;
use App\Service\CartService;
use App\Shipping\UndeliverableCountryException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Passage de commande : aperçu (sans écriture) et confirmation (transaction + transition « checkout »).
 *
 * Toutes les erreurs métier sont levées AVANT d'ouvrir la transaction : Doctrine ORM 3 ferme
 * l'EntityManager sur toute exception levée dans wrapInTransaction().
 */
final class CheckoutHandler
{
    public function __construct(
        private readonly CartService $cart,
        private readonly AddressRepository $addresses,
        private readonly OrderBuilder $builder,
        private readonly OrderWorkflow $workflow,
        private readonly EntityManagerInterface $entityManager,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @return list<Address> adresses du client (page de choix)
     */
    public function addressesFor(User $user): array
    {
        return $this->addresses->findByUser($user);
    }

    /**
     * @throws CheckoutException
     * @throws AddressNotFoundException
     * @throws UndeliverableCountryException
     */
    public function preview(User $user, string $shippingId, ?string $billingId): CheckoutPreview
    {
        [$order, $shipping, $billing] = $this->prepare($user, $shippingId, $billingId);

        return new CheckoutPreview($order, $shipping, $billing);
    }

    /**
     * @throws CheckoutException
     * @throws AddressNotFoundException
     * @throws UndeliverableCountryException
     */
    public function placeOrder(User $user, PlaceOrderPayload $payload): Order
    {
        [$order] = $this->prepare($user, $payload->shipping, $payload->billing);

        if ($order->getTotalInclVatInCents() !== $payload->expectedTotalInclVatInCents) {
            throw new PriceChangedException();
        }

        // Filet de sécurité : une commande construite par OrderBuilder doit toujours être valide.
        if (\count($this->validator->validate($order)) > 0) {
            throw new \LogicException('La commande construite est invalide.');
        }

        $this->entityManager->wrapInTransaction(function () use ($order): void {
            $this->entityManager->persist($order);
            $this->workflow->apply($order, OrderTransition::Checkout);
        });

        // Après le commit seulement : un échec de la transaction laisse le panier intact.
        $this->cart->clear();

        return $order;
    }

    /**
     * @return array{Order, Address, Address}
     *
     * @throws CheckoutException
     * @throws AddressNotFoundException
     * @throws UndeliverableCountryException
     */
    private function prepare(User $user, string $shippingId, ?string $billingId): array
    {
        // Rechargement du panier depuis la base : c'est le contrôle de stock (ADR 0003 §6).
        $lines = $this->cart->getLines();
        $adjustments = $this->cart->getAdjustments();
        if ([] !== $adjustments) {
            throw new CartChangedException($adjustments);
        }
        if ([] === $lines) {
            throw new EmptyCartException();
        }

        $shipping = $this->addresses->findOneOwnedBy($shippingId, $user) ?? throw new AddressNotFoundException();
        $billing = null === $billingId || '' === $billingId
            ? $shipping
            : ($this->addresses->findOneOwnedBy($billingId, $user) ?? throw new AddressNotFoundException());

        return [$this->builder->build($user, $shipping, $billing, $lines), $shipping, $billing];
    }
}
