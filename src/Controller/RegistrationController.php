<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Exception\EmailDejaUtiliseException;
use App\Form\RegistrationFormType;
use App\Service\UserRegistrar;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserRegistrar $registrar,
        private readonly Security $security,
        #[Autowire(service: 'limiter.inscription')]
        private readonly RateLimiterFactoryInterface $inscriptionLimiter,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        if ($request->isMethod('POST') && !$this->inscriptionLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            return $this->render('security/register_limite.html.twig', [], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $form = $this->createForm(RegistrationFormType::class, new RegistrationData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $this->registrar->register($form->getData());
            } catch (EmailDejaUtiliseException) {
                $form->get('email')->addError(new FormError('Cette adresse e-mail est déjà utilisée.'));

                return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->security->login($user, 'form_login', 'main');
            $this->addFlash('success', 'Votre compte a été créé. Bienvenue !');

            return $this->redirectToRoute('app_account');
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }
}
