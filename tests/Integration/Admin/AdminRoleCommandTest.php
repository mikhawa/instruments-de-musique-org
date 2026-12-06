<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Factory\UserFactory;
use App\Tests\Support\IntegrationTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class AdminRoleCommandTest extends IntegrationTestCase
{
    private function lancer(string $email, bool $retirer = false): CommandTester
    {
        $kernel = self::bootKernel();
        $commande = (new Application($kernel))->find('app:utilisateur:role-admin');
        $testeur = new CommandTester($commande);
        $testeur->execute(['email' => $email] + ($retirer ? ['--retirer' => true] : []));

        return $testeur;
    }

    public function testAttributionPuisRetrait(): void
    {
        UserFactory::createOne(['email' => 'premier@example.test', 'roles' => ['ROLE_ADMIN']]);
        UserFactory::createOne(['email' => 'second@example.test']);

        self::assertSame(0, $this->lancer('Second@example.test')->getStatusCode());
        self::assertSame(0, $this->lancer('second@example.test')->getStatusCode(), 'Déjà administrateur : code 0.');
        self::assertSame(0, $this->lancer('second@example.test', true)->getStatusCode());
        self::assertSame(0, $this->lancer('second@example.test', true)->getStatusCode(), 'Plus administrateur : code 0.');
    }

    public function testEmailInconnu(): void
    {
        self::assertSame(1, $this->lancer('inconnu@example.test')->getStatusCode());
    }

    public function testDernierAdministrateurRefuse(): void
    {
        UserFactory::createOne(['email' => 'seul@example.test', 'roles' => ['ROLE_ADMIN']]);

        $testeur = $this->lancer('seul@example.test', true);

        self::assertSame(1, $testeur->getStatusCode());
        self::assertStringContainsString('dernier administrateur', $testeur->getDisplay());
    }
}
