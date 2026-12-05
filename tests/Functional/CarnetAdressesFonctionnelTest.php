<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Address\AddressBook;
use App\Entity\Address;
use App\Factory\AddressFactory;
use App\Factory\UserFactory;
use App\Tests\Support\CommandeWebTestCase;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Carnet d'adresses du compte : CRUD, limite, 404 pour l'adresse d'un autre, paramètre « retour ».
 */
final class CarnetAdressesFonctionnelTest extends CommandeWebTestCase
{
    private const array CHAMPS = [
        'address_form[label]' => 'Bureau',
        'address_form[firstName]' => 'Léa',
        'address_form[lastName]' => 'Martin',
        'address_form[line1]' => '3 place du Marché',
        'address_form[postalCode]' => '5000',
        'address_form[city]' => 'Namur',
        'address_form[countryCode]' => 'BE',
    ];

    private function nombreDAdresses(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(Address::class)->count([]);
    }

    public function testCreationModificationEtSuppression(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/adresses/nouvelle');
        $this->client->submitForm('Enregistrer', self::CHAMPS);
        self::assertResponseRedirects('/compte/adresses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Adresse enregistrée');
        self::assertSelectorTextContains('.address-list', '3 place du Marché');

        $adresse = self::getContainer()->get(EntityManagerInterface::class)->getRepository(Address::class)->findOneBy([]);
        self::assertInstanceOf(Address::class, $adresse);
        $id = $adresse->getId()->toRfc4122();

        $this->client->request('GET', '/compte/adresses/'.$id.'/modifier');
        $this->client->submitForm('Enregistrer', ['address_form[city]' => 'Liège']);
        self::assertResponseRedirects('/compte/adresses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.address-list', 'Liège');

        $this->client->submitForm('Supprimer');
        self::assertResponseRedirects('/compte/adresses');
        self::assertSame(0, $this->nombreDAdresses(), 'L\'adresse est supprimée (avec son jeton CSRF).');
    }

    public function testSuppressionSansJetonCsrfDonne403(): void
    {
        $user = $this->connecter();
        $adresse = AddressFactory::createOne(['user' => $user]);

        $this->client->request('POST', '/compte/adresses/'.$adresse->getId()->toRfc4122().'/supprimer', ['_token' => 'invalide']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->nombreDAdresses());
    }

    public function testOnziemeAdresseRefusee(): void
    {
        $user = $this->connecter();
        AddressFactory::createMany(AddressBook::MAX_ADDRESSES, ['user' => $user]);

        $this->client->request('GET', '/compte/adresses/nouvelle');
        $this->client->submitForm('Enregistrer', self::CHAMPS);

        self::assertResponseRedirects('/compte/adresses');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'plus de '.AddressBook::MAX_ADDRESSES.' adresses');
        self::assertSame(AddressBook::MAX_ADDRESSES, $this->nombreDAdresses(), 'Aucune onzième adresse ne doit être créée.');
    }

    public function testModificationDeLAdresseDUnAutreDonne404(): void
    {
        $etrangere = AddressFactory::createOne(['user' => UserFactory::createOne()]);
        $this->connecter();

        $this->client->request('GET', '/compte/adresses/'.$etrangere->getId()->toRfc4122().'/modifier');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/compte/adresses/'.$etrangere->getId()->toRfc4122().'/modifier', ['address_form' => ['city' => 'Pirate']]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSuppressionDeLAdresseDUnAutreDonne404MemeAvecUnJetonValide(): void
    {
        $etrangere = AddressFactory::createOne(['user' => UserFactory::createOne()]);
        $this->connecter();
        $this->client->request('GET', '/compte/adresses');

        $this->client->request('POST', '/compte/adresses/'.$etrangere->getId()->toRfc4122().'/supprimer', [
            '_token' => $this->jetonCsrfDeLaSession('adresse-supprimer-'.$etrangere->getId()),
        ]);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->nombreDAdresses(), 'L\'adresse de l\'autre est intacte.');
    }

    public function testRetourCommandeRedirigeVersLeCheckout(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/adresses/nouvelle?retour=commande');
        $this->client->submitForm('Enregistrer', self::CHAMPS);

        self::assertResponseRedirects('/commande');
    }

    public function testRetourVersUneUrlExterneEstIgnore(): void
    {
        $this->connecter();

        $this->client->request('GET', '/compte/adresses/nouvelle?retour=https://exemple.org');
        $this->client->submitForm('Enregistrer', self::CHAMPS);

        self::assertResponseRedirects('/compte/adresses');
    }
}
