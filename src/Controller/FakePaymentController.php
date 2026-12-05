<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\FakePaymentPayload;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Payment\Fake\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentHandling;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResultHandler;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Passerelle bancaire simulée (sandbox) : trois scénarios, aucun débit réel. 404 si une autre passerelle est active.
 */
#[IsGranted('ROLE_USER')]
#[Route('/commande/{id}/paiement-factice', requirements: ['id' => Requirement::UUID_V7])]
final class FakePaymentController extends AbstractController
{
    use CsrfProtectedTrait;
    use RateLimitedTrait;

    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly FakePaymentGateway $fake,
        private readonly PaymentResultHandler $handler,
        #[Autowire(service: 'limiter.paiement_factice')]
        private readonly RateLimiterFactoryInterface $fakePaymentLimiter,
    ) {
    }

    #[Route('', name: 'app_fake_payment', methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function show(#[MapEntity(expr: 'repository.findOneWithDetails(id)')] Order $order): Response
    {
        $this->denyUnlessFakeGateway();

        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            return $this->redirectNotPayable($order);
        }

        return $this->render('payment/fake_gateway.html.twig', ['order' => $order]);
    }

    #[Route('', name: 'app_fake_payment_submit', methods: ['POST'])]
    #[IsGranted(OrderVoter::PAY, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function submit(Request $request, #[CurrentUser] User $user, #[MapEntity] Order $order, #[MapRequestPayload] FakePaymentPayload $payload): Response
    {
        $this->denyUnlessFakeGateway();
        $this->denyUnlessCsrfValid($request, 'paiement-factice-'.$order->getId());
        $this->denyUnlessWithinRateLimit($this->fakePaymentLimiter, (string) $user->getId());

        $scenario = $payload->scenario ?? throw new \LogicException('Scénario absent malgré la validation.');
        $handling = $this->handler->handle($this->fake->simulate($order, $scenario));

        return $this->redirectAfter($handling, $order);
    }

    private function redirectAfter(PaymentHandling $handling, Order $order): RedirectResponse
    {
        $route = 'app_account_order_show';

        switch ($handling->outcome) {
            case PaymentOutcome::Paid:
                $this->addFlash('success', \sprintf('Paiement accepté : commande %s payée. Un email de confirmation vous a été envoyé.', $order->getReference()));
                break;
            case PaymentOutcome::AlreadyPaid:
                $this->addFlash('info', 'Cette commande est déjà payée.');
                break;
            case PaymentOutcome::Declined:
                $this->addFlash('error', 'Paiement refusé : fonds insuffisants. Aucun montant n\'a été débité.');
                $route = 'app_checkout_payment';
                break;
            case PaymentOutcome::OutOfStock:
                $this->addFlash('error', 'Paiement impossible : un article n\'est plus disponible en quantité suffisante.');
                foreach ($handling->shortages as $shortage) {
                    $this->addFlash('error', $shortage->message());
                }
                $this->addFlash('info', \sprintf('Votre commande %s a été annulée. Aucun montant n\'a été débité.', $order->getReference()));
                break;
            case PaymentOutcome::NotPayable:
                $this->addFlash('error', 'Cette commande ne peut plus être payée.');
                break;
            case PaymentOutcome::Cancelled:
                $this->addFlash('info', \sprintf('Paiement abandonné : la commande %s est annulée.', $order->getReference()));
                break;
            case PaymentOutcome::AlreadyCancelled:
                $this->addFlash('info', 'Cette commande est déjà annulée.');
                break;
            case PaymentOutcome::NotCancellable:
                $this->addFlash('error', 'Cette commande ne peut plus être annulée.');
                break;
            case PaymentOutcome::UnknownOrder:
                throw new \LogicException('Commande inconnue alors qu\'elle vient d\'être résolue.');
        }

        return $this->redirectToRoute($route, ['id' => $order->getId()]);
    }

    private function denyUnlessFakeGateway(): void
    {
        if (!$this->gateway instanceof FakePaymentGateway) {
            throw $this->createNotFoundException();
        }

        $this->fake->assertAllowed();
    }

    private function redirectNotPayable(Order $order): RedirectResponse
    {
        $this->addFlash('info', match ($order->getStatus()) {
            OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded => 'Cette commande est déjà payée.',
            default => 'Cette commande ne peut plus être payée.',
        });

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()]);
    }
}
