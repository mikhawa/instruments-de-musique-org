<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\AccountDeletionFormType;
use App\Gdpr\AccountAnonymizer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Suppression (anonymisation) du compte par son titulaire. Refusée aux administrateurs.
 */
#[IsGranted('ROLE_USER')]
final class AccountDeletionController extends AbstractController
{
    use CsrfProtectedTrait;

    public const string CSRF_ID = 'compte-supprimer';

    public function __construct(
        private readonly AccountAnonymizer $anonymizer,
        private readonly Security $security,
    ) {
    }

    #[Route('/compte/supprimer', name: 'app_account_delete', methods: ['GET', 'POST'])]
    public function delete(Request $request, #[CurrentUser] User $user): Response
    {
        if ($request->isMethod('POST')) {
            $this->denyUnlessCsrfValid($request, self::CSRF_ID);
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            $this->addFlash('error', 'Un compte administrateur ne peut pas être supprimé depuis cette page.');

            return $this->redirectToRoute('app_account');
        }

        $form = $this->createForm(AccountDeletionFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->anonymizer->anonymize($user);
            // Déconnexion et invalidation de la session (CSRF du logout non requis : l'action est déjà protégée).
            $this->security->logout(false);
            $this->addFlash('success', 'Votre compte a été supprimé. Vos commandes payées sont conservées sans données personnelles directes.');

            return $this->redirectToRoute('app_home');
        }

        return $this->render('account/delete.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
