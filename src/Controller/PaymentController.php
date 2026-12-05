<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Inventory\StockKeeper;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page de paiement du tunnel : récapitulatif, puis départ vers la passerelle active.
 */
#[IsGranted('ROLE_USER')]
#[Route('/commande/{id}/paiement', requirements: ['id' => Requirement::UUID_V7])]
final class PaymentController extends AbstractController
{
    use CsrfProtectedTrait;

    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly StockKeeper $stock,
    ) {
    }

    #[Route('', name: 'app_checkout_payment', methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function show(#[MapEntity(expr: 'repository.findOneWithDetails(id)')] Order $order): Response
    {
        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            return $this->redirectNotPayable($order);
        }

        return $this->render('payment/show.html.twig', [
            'order' => $order,
            'shortages' => $this->stock->previewShortages($order),
            'gatewayName' => $this->gateway->getName(),
        ]);
    }

    #[Route('', name: 'app_checkout_payment_start', methods: ['POST'])]
    #[IsGranted(OrderVoter::PAY, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function start(Request $request, #[MapEntity] Order $order): Response
    {
        $this->denyUnlessCsrfValid($request, 'paiement-demarrer-'.$order->getId());

        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            return $this->redirectNotPayable($order);
        }

        return $this->redirect($this->gateway->start($order), Response::HTTP_SEE_OTHER);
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
