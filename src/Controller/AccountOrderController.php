<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Entity\User;
use App\Order\CancellationResult;
use App\Order\CustomerOrderCanceller;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes du client connecté. Une commande d'un autre client renvoie une 404 (jamais 403).
 */
#[IsGranted('ROLE_USER')]
#[Route('/compte/commandes')]
final class AccountOrderController extends AbstractController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly CustomerOrderCanceller $canceller,
    ) {
    }

    #[Route('', name: 'app_account_orders', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('account/orders/index.html.twig', [
            'orders' => $this->orders->findPlacedByUser($user),
        ]);
    }

    #[Route('/{id}', name: 'app_account_order_show', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function show(#[MapEntity(expr: 'repository.findOneWithDetails(id)')] Order $order): Response
    {
        return $this->render('account/orders/show.html.twig', [
            'order' => $order,
            'countries' => Countries::getNames('fr'),
        ]);
    }

    #[Route('/{id}/annuler', name: 'app_account_order_cancel', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted(OrderVoter::CANCEL, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    #[IsCsrfTokenValid(new Expression('"commande-annuler-" ~ args["order"].getId()'), tokenKey: '_token')]
    public function cancel(#[MapEntity] Order $order): Response
    {
        match ($this->canceller->cancel($order)) {
            CancellationResult::Cancelled => $this->addFlash('success', \sprintf('Commande %s annulée.', $order->getReference())),
            CancellationResult::AlreadyCancelled => $this->addFlash('info', 'Cette commande est déjà annulée.'),
            CancellationResult::NotCancellable => $this->addFlash('error', 'Cette commande ne peut plus être annulée.'),
        };

        return $this->redirectToRoute('app_account_order_show', ['id' => $order->getId()]);
    }
}
