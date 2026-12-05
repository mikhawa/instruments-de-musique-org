<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CheckoutAddressesQuery;
use App\Dto\PlaceOrderPayload;
use App\Entity\User;
use App\Order\CheckoutHandler;
use App\Order\Exception\AddressNotFoundException;
use App\Order\Exception\CheckoutException;
use App\Order\Exception\PriceChangedException;
use App\Service\CartService;
use App\Shipping\ShippingCostCalculator;
use App\Shipping\UndeliverableCountryException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Intl\Countries;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Passage de commande : choix des adresses, récapitulatif, confirmation.
 */
#[IsGranted('ROLE_USER')]
#[Route('/commande')]
final class CheckoutController extends AbstractController
{
    use CsrfProtectedTrait;
    use RateLimitedTrait;

    public function __construct(
        private readonly CheckoutHandler $checkout,
        private readonly CartService $cart,
        private readonly ShippingCostCalculator $shipping,
        #[Autowire(service: 'limiter.commande')]
        private readonly RateLimiterFactoryInterface $commandeLimiter,
    ) {
    }

    #[Route('', name: 'app_checkout', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        if (0 === $this->cart->count()) {
            $this->addFlash('warning', 'Votre panier est vide.');

            return $this->redirectToRoute('app_cart');
        }

        $addresses = $this->checkout->addressesFor($user);
        if ([] === $addresses) {
            $this->addFlash('warning', 'Ajoutez une adresse de livraison pour passer commande.');

            return $this->redirectToRoute('app_account_address_new', ['retour' => 'commande']);
        }

        $deliverable = [];
        foreach ($addresses as $address) {
            $deliverable[$address->getId()->toRfc4122()] = $this->shipping->isDeliverable((string) $address->getCountryCode());
        }

        return $this->render('checkout/addresses.html.twig', [
            'addresses' => $addresses,
            'deliverable' => $deliverable,
            'countries' => Countries::getNames('fr'),
        ]);
    }

    #[Route('/recapitulatif', name: 'app_checkout_review', methods: ['GET'])]
    public function review(#[CurrentUser] User $user, #[MapQueryString] CheckoutAddressesQuery $query): Response
    {
        try {
            $preview = $this->checkout->preview($user, $query->shipping, $query->billing);
        } catch (CheckoutException $e) {
            return $this->failToCart($e);
        } catch (UndeliverableCountryException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_checkout');
        } catch (AddressNotFoundException) {
            throw $this->createNotFoundException();
        }

        return $this->render('checkout/review.html.twig', [
            'preview' => $preview,
            'billing' => $query->billing,
            'countries' => Countries::getNames('fr'),
        ]);
    }

    #[Route('/confirmer', name: 'app_checkout_place', methods: ['POST'])]
    public function place(Request $request, #[CurrentUser] User $user, #[MapRequestPayload] PlaceOrderPayload $payload): Response
    {
        $this->denyUnlessCsrfValid($request, 'commande-confirmer');
        $this->denyUnlessWithinRateLimit($this->commandeLimiter, (string) $user->getId());

        try {
            $order = $this->checkout->placeOrder($user, $payload);
        } catch (PriceChangedException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_checkout_review', array_filter([
                'shipping' => $payload->shipping,
                'billing' => $payload->billing,
            ]));
        } catch (CheckoutException $e) {
            return $this->failToCart($e);
        } catch (UndeliverableCountryException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_checkout');
        } catch (AddressNotFoundException) {
            throw $this->createNotFoundException();
        }

        $this->addFlash('success', \sprintf('Commande %s enregistrée. Procédez au paiement.', $order->getReference()));

        return $this->redirectToRoute('app_checkout_payment', ['id' => $order->getId()]);
    }

    private function failToCart(CheckoutException $e): RedirectResponse
    {
        foreach ($e->getUserMessages() as $message) {
            $this->addFlash('error', $message);
        }

        return $this->redirectToRoute('app_cart');
    }
}
