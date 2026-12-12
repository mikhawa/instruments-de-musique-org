<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Security\AdminRoleChangeResult;
use App\Security\AdminRoleManager;
use App\Tests\Support\IntegrationTestCase;

final class AdminRoleManagerTest extends IntegrationTestCase
{
    private function gestionnaire(): AdminRoleManager
    {
        return self::getContainer()->get(AdminRoleManager::class);
    }

    private function admin(): User
    {
        return UserFactory::createOne(['roles' => ['ROLE_ADMIN']]);
    }

    private function estAdmin(User $user): bool
    {
        $roles = (string) $this->connection()->fetchOne('SELECT roles FROM user WHERE id = :id', ['id' => $user->getId()->toBinary()]);

        return str_contains($roles, 'ROLE_ADMIN');
    }

    public function testAttribution(): void
    {
        $user = UserFactory::createOne();

        self::assertSame(AdminRoleChangeResult::Granted, $this->gestionnaire()->grant($user, null));
        self::assertTrue($this->estAdmin($user));
    }

    public function testDejaAdministrateur(): void
    {
        self::assertSame(AdminRoleChangeResult::AlreadyAdmin, $this->gestionnaire()->grant($this->admin(), null));
    }

    public function testCompteAnonymise(): void
    {
        $user = UserFactory::createOne();
        $user->anonymize('anonyme-x@anonyme.invalid', '!inutilisable');
        $this->em()->flush();

        self::assertSame(AdminRoleChangeResult::Anonymized, $this->gestionnaire()->grant($user, null));
        self::assertFalse($this->estAdmin($user));
    }

    public function testRetraitParUnAutreAdministrateur(): void
    {
        $actor = $this->admin();
        $cible = $this->admin();

        self::assertSame(AdminRoleChangeResult::Revoked, $this->gestionnaire()->revoke($cible, $actor));
        self::assertFalse($this->estAdmin($cible));
        self::assertTrue($this->estAdmin($actor));
    }

    public function testRetraitSurSoiMemeRefuse(): void
    {
        $actor = $this->admin();
        $this->admin();

        self::assertSame(AdminRoleChangeResult::SelfRevocation, $this->gestionnaire()->revoke($actor, $actor));
        self::assertTrue($this->estAdmin($actor));
    }

    public function testRetraitDuDernierAdministrateurRefuse(): void
    {
        $seul = $this->admin();

        self::assertSame(AdminRoleChangeResult::LastAdmin, $this->gestionnaire()->revoke($seul, null));
        self::assertTrue($this->estAdmin($seul));
    }

    public function testRetraitSurUnNonAdministrateur(): void
    {
        $this->admin();

        self::assertSame(AdminRoleChangeResult::NotAdmin, $this->gestionnaire()->revoke(UserFactory::createOne(), null));
    }

    public function testRetraitParLaConsole(): void
    {
        $this->admin();
        $cible = $this->admin();

        self::assertSame(AdminRoleChangeResult::Revoked, $this->gestionnaire()->revoke($cible, null));
    }

    public function testUnAdministrateurAnonymiseNeCompteplus(): void
    {
        $anonyme = $this->admin();
        $anonyme->anonymize('anonyme-y@anonyme.invalid', '!inutilisable');
        $this->em()->flush();
        $vrai = $this->admin();

        self::assertSame(AdminRoleChangeResult::LastAdmin, $this->gestionnaire()->revoke($vrai, null));
    }
}
