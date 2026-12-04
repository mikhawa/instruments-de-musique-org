<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\User;
use App\Security\UserChecker;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

final class UserCheckerTest extends TestCase
{
    public function testCompteAnonymiseRefuse(): void
    {
        $user = new User();
        $user->anonymize('anonyme-1@anonyme.invalid', 'inutilisable');

        $this->expectException(CustomUserMessageAccountStatusException::class);
        $this->expectExceptionMessage('Invalid credentials.');

        (new UserChecker())->checkPreAuth($user);
    }

    public function testCompteNormalAccepte(): void
    {
        $checker = new UserChecker();
        $user = new User();

        $checker->checkPreAuth($user);
        $checker->checkPostAuth($user);

        $this->addToAssertionCount(1);
    }
}
