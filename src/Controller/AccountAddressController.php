<?php

declare(strict_types=1);

namespace App\Controller;

use App\Address\AddressBook;
use App\Address\AddressBookFullException;
use App\Dto\AddressData;
use App\Entity\Address;
use App\Entity\User;
use App\Form\AddressFormType;
use App\Repository\AddressRepository;
use App\Security\Voter\AddressVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Intl\Countries;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Carnet d'adresses du client connecté. Une adresse d'un autre client renvoie une 404 (jamais 403).
 */
#[IsGranted('ROLE_USER')]
#[Route('/compte/adresses')]
final class AccountAddressController extends AbstractController
{
    /** Seule valeur acceptée pour `?retour=` : le client revient au passage de commande. */
    private const string RETOUR_COMMANDE = 'commande';

    public function __construct(
        private readonly AddressBook $addressBook,
        private readonly AddressRepository $addresses,
    ) {
    }

    #[Route('', name: 'app_account_addresses', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        $addresses = $this->addresses->findByUser($user);

        return $this->render('account/addresses/index.html.twig', [
            'addresses' => $addresses,
            'undeliverable' => $this->addressBook->undeliverableIds($addresses),
            'countries' => Countries::getNames('fr'),
            'max' => AddressBook::MAX_ADDRESSES,
        ]);
    }

    #[Route('/nouvelle', name: 'app_account_address_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $retour = self::RETOUR_COMMANDE === $request->query->get('retour') ? self::RETOUR_COMMANDE : null;

        $form = $this->createForm(AddressFormType::class, new AddressData());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->addressBook->create($user, $form->getData());
            } catch (AddressBookFullException $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('app_account_addresses');
            }
            $this->addFlash('success', 'Adresse enregistrée.');

            return self::RETOUR_COMMANDE === $retour
                ? $this->redirectToRoute('app_checkout')
                : $this->redirectToRoute('app_account_addresses');
        }

        return $this->render('account/addresses/form.html.twig', [
            'form' => $form,
            'titre' => 'Nouvelle adresse',
            'retour' => $retour,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}/modifier', name: 'app_account_address_edit', requirements: ['id' => Requirement::UUID_V7], methods: ['GET', 'POST'])]
    #[IsGranted(AddressVoter::MANAGE, 'address', statusCode: Response::HTTP_NOT_FOUND)]
    public function edit(Request $request, #[MapEntity] Address $address): Response
    {
        $form = $this->createForm(AddressFormType::class, AddressData::fromAddress($address));
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->addressBook->update($address, $form->getData());
            $this->addFlash('success', 'Adresse modifiée.');

            return $this->redirectToRoute('app_account_addresses');
        }

        return $this->render('account/addresses/form.html.twig', [
            'form' => $form,
            'titre' => 'Modifier l\'adresse',
            'retour' => null,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id}/supprimer', name: 'app_account_address_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsGranted(AddressVoter::MANAGE, 'address', statusCode: Response::HTTP_NOT_FOUND)]
    #[IsCsrfTokenValid(new Expression('"adresse-supprimer-" ~ args["address"].getId()'), tokenKey: '_token')]
    public function delete(#[MapEntity] Address $address): Response
    {
        $this->addressBook->delete($address);
        $this->addFlash('success', 'Adresse supprimée.');

        return $this->redirectToRoute('app_account_addresses');
    }
}
