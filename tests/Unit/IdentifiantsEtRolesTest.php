<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Address;
use App\Enum\OrderStatus;
use App\Tests\Support\Construction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\UuidV7;

final class IdentifiantsEtRolesTest extends TestCase
{
    public function testUserPossedeUnUuidV7DesLaConstruction(): void
    {
        self::assertInstanceOf(UuidV7::class, Construction::user()->getId(), 'User doit avoir un UUID v7.');
    }

    public function testOrderPossedeUnUuidV7EtDemarreEnCart(): void
    {
        $order = Construction::order();

        self::assertInstanceOf(UuidV7::class, $order->getId(), 'Order doit avoir un UUID v7.');
        self::assertSame(OrderStatus::Cart, $order->getStatus(), 'Une commande démarre au statut cart.');
        self::assertNull($order->getReference(), 'Pas de numéro tant que la commande est un panier.');
    }

    public function testAddressPossedeUnUuidV7DesLaConstruction(): void
    {
        self::assertInstanceOf(UuidV7::class, (new Address(Construction::user()))->getId(), 'Address doit avoir un UUID v7.');
    }

    public function testDeuxCommandesOntDesIdentifiantsDistincts(): void
    {
        self::assertFalse(Construction::order()->getId()->equals(Construction::order()->getId()), 'Les UUID doivent être uniques.');
    }

    public function testGetRolesContientToujoursRoleUser(): void
    {
        $user = Construction::user();
        self::assertContains('ROLE_USER', $user->getRoles(), 'ROLE_USER par défaut.');

        $user->setRoles(['ROLE_ADMIN']);
        self::assertContains('ROLE_USER', $user->getRoles(), 'ROLE_USER reste présent avec un autre rôle.');
        self::assertContains('ROLE_ADMIN', $user->getRoles(), 'Le rôle ajouté est conservé.');

        $user->setRoles(['ROLE_USER']);
        self::assertSame(['ROLE_USER'], $user->getRoles(), 'Pas de doublon de ROLE_USER.');
    }

    public function testAnonymizeEffaceLesDonneesPersonnelles(): void
    {
        $user = Construction::user()->setRoles(['ROLE_ADMIN']);
        $user->addAddress(new Address($user));
        $at = new \DateTimeImmutable('2026-12-04 10:00:00');

        $user->anonymize('anonyme-abc@anonyme.invalid', '!inutilisable', $at);

        self::assertStringEndsWith('.invalid', (string) $user->getEmail(), 'L\'email doit être en .invalid.');
        self::assertSame('Anonyme', $user->getFirstName(), 'Prénom remplacé.');
        self::assertSame('', $user->getLastName(), 'Nom vidé.');
        self::assertSame(['ROLE_USER'], $user->getRoles(), 'Plus aucun rôle propre (ROLE_USER implicite seulement).');
        self::assertSame('!inutilisable', $user->getPassword(), 'Mot de passe inutilisable.');
        self::assertSame($at, $user->getAnonymizedAt(), 'anonymizedAt renseigné.');
        self::assertTrue($user->isAnonymized());
        self::assertCount(0, $user->getAddresses(), 'Le carnet d\'adresses est vidé.');
    }
}
