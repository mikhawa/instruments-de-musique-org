<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\Support\CommandeWebTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Thème clair / sombre lu dans le cookie `theme` (ADR 0006) : liste blanche, aucune valeur brute réécrite.
 */
final class ThemeCookieTest extends CommandeWebTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'compte' => ['/compte'];
    }

    #[DataProvider('pages')]
    public function testSansCookiePasDAttribut(string $url): void
    {
        $this->ouvrir($url);

        self::assertSelectorNotExists('html[data-theme]');
    }

    #[DataProvider('pages')]
    public function testCookieValideDefinitLeTheme(string $url): void
    {
        foreach (['light', 'dark'] as $theme) {
            $this->ouvrir($url, $theme);

            self::assertSelectorExists('html[data-theme="'.$theme.'"]');
        }
    }

    #[DataProvider('pages')]
    public function testValeurForgeeEstIgnoreeEtNeSortPas(string $url): void
    {
        foreach (['dark"><script>alert(1)</script>', 'DARK', 'sepia'] as $forge) {
            $this->ouvrir($url, $forge);

            self::assertSelectorNotExists('html[data-theme]');
            $contenu = (string) $this->client->getResponse()->getContent();
            self::assertStringNotContainsString($forge, $contenu);
            self::assertStringNotContainsString('alert(1)', $contenu);
        }
    }

    public function testLeBoutonDeBasculeEstRendu(): void
    {
        $this->ouvrir('/', 'dark');

        self::assertSelectorExists('button[data-controller="theme"][aria-pressed="true"]');
        $this->ouvrir('/', 'light');
        self::assertSelectorExists('button[data-controller="theme"][aria-pressed="false"]');
        $this->ouvrir('/');
        self::assertSelectorExists('button[data-controller="theme"]:not([aria-pressed])');
        self::assertSelectorExists('button[data-controller="theme"][hidden]');
    }

    private function ouvrir(string $url, ?string $theme = null): void
    {
        $this->client->getCookieJar()->clear();
        if ('/compte' === $url) {
            $this->connecter();
        }
        if (null !== $theme) {
            $this->client->getCookieJar()->set(new Cookie('theme', $theme));
        }
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }
}
