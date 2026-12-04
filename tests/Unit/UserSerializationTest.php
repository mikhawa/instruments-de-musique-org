<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserSerializationTest extends TestCase
{
    public function testLeHashNEstPasStockeEnSession(): void
    {
        $user = (new User())->setPassword('$2y$hash-secret');

        $donnees = $user->__serialize();

        self::assertNotContains('$2y$hash-secret', $donnees);
        self::assertContains(hash('crc32c', '$2y$hash-secret'), $donnees);
    }
}
