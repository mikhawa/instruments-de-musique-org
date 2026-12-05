<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Address;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Factory\UserFactory;
use App\Gdpr\AccountAnonymizer;
use App\Tests\Support\IntegrationTestCase;

final class AccountAnonymizerTest extends IntegrationTestCase
{
    private function anonymiseur(): AccountAnonymizer
    {
        return self::getContainer()->get(AccountAnonymizer::class);
    }

    private function relire(Order $order): Order
    {
        return $this->em()->find(Order::class, $order->getId()) ?? self::fail('Commande introuvable.');
    }

    public function testCommandeEnAttenteAnnuleeEtAdressesAnonymisees(): void
    {
        $user = UserFactory::createOne();
        $order = $this->passerCommande($user, OrderStatus::PendingPayment);
        $reference = $order->getReference();

        $this->anonymiseur()->anonymize($user);

        $this->em()->clear();
        $relue = $this->relire($order);
        self::assertSame(OrderStatus::Cancelled, $relue->getStatus());
        self::assertSame($reference, $relue->getReference());
        self::assertNotNull($relue->getAddressesAnonymizedAt());
        self::assertSame('', $relue->getShippingAddress()->getLine1(), 'Les données personnelles sont effacées.');
        self::assertSame('BE', $relue->getShippingAddress()->getCountryCode(), 'Le pays est conservé (TVA).');
        self::assertSame('BE', $relue->getBillingAddress()->getCountryCode());
    }

    public function testCommandeAnnuleeEstAnonymisee(): void
    {
        $user = UserFactory::createOne();
        $order = $this->passerCommande($user, OrderStatus::Cancelled);

        $this->anonymiseur()->anonymize($user);

        $this->em()->clear();
        $relue = $this->relire($order);
        self::assertSame(OrderStatus::Cancelled, $relue->getStatus());
        self::assertNotNull($relue->getAddressesAnonymizedAt());
    }

    public function testCommandesPayeesExpedieesEtRemboursesIntactes(): void
    {
        $user = UserFactory::createOne();
        $commandes = [];
        foreach ([OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded] as $etat) {
            $commandes[$etat->value] = $this->passerCommande($user, $etat);
        }

        $this->anonymiseur()->anonymize($user);

        $this->em()->clear();
        foreach ($commandes as $valeur => $order) {
            $relue = $this->relire($order);
            self::assertSame(OrderStatus::from($valeur), $relue->getStatus(), sprintf('La commande « %s » garde son statut.', $valeur));
            self::assertNull($relue->getAddressesAnonymizedAt(), sprintf('La commande « %s » est conservée telle quelle (obligation légale).', $valeur));
            self::assertNotSame('', $relue->getShippingAddress()->getLine1());
        }
    }

    public function testCarnetVideEtCompteAnonymise(): void
    {
        $user = UserFactory::createOne(['email' => 'avant@example.test']);
        $this->passerCommande($user, OrderStatus::Paid);
        $idUtilisateur = $user->getId();
        self::assertGreaterThan(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM address'), 'Le carnet n\'est pas vide au départ.');

        $this->anonymiseur()->anonymize($user);

        $this->em()->clear();
        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM address'), 'Les lignes du carnet sont supprimées.');
        $relu = $this->em()->find(User::class, $idUtilisateur);
        self::assertInstanceOf(User::class, $relu, 'La ligne user est conservée.');
        self::assertStringEndsWith('@anonyme.invalid', (string) $relu->getEmail());
        self::assertSame(['ROLE_USER'], $relu->getRoles(), 'Plus aucun rôle hormis le rôle implicite.');
        self::assertSame('[]', $this->connection()->fetchOne('SELECT roles FROM user WHERE id = :id', ['id' => $idUtilisateur->toBinary()]), 'Aucun rôle stocké.');
        self::assertNotNull($relu->getAnonymizedAt());
        self::assertSame(0, $this->em()->getRepository(Address::class)->count([]));
    }

    public function testSecondAppelLeveUneLogicException(): void
    {
        $user = UserFactory::createOne();
        $this->anonymiseur()->anonymize($user);

        $this->expectException(\LogicException::class);
        $this->anonymiseur()->anonymize($user);
    }
}
