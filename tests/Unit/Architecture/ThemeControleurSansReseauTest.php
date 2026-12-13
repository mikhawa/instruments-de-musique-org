<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * ADR 0006 : la bascule de thème n'émet aucune requête réseau (le cookie fait foi au rendu serveur).
 */
final class ThemeControleurSansReseauTest extends TestCase
{
    public function testLeControleurDeThemeNeFaitAucuneRequeteReseau(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3).'/assets/controllers/theme_controller.js');

        self::assertNotSame('', $source);
        self::assertStringNotContainsString('fetch(', $source);
        self::assertStringNotContainsString('XMLHttpRequest', $source);
    }
}
