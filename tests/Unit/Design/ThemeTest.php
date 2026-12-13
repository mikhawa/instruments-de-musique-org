<?php

declare(strict_types=1);

namespace App\Tests\Unit\Design;

use App\Design\Theme;
use App\Twig\ThemeExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ThemeTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, string|null}>
     */
    public static function valeurs(): iterable
    {
        yield 'clair' => ['light', 'light'];
        yield 'sombre' => ['dark', 'dark'];
        yield 'vide' => ['', null];
        yield 'casse' => ['Dark', null];
        yield 'inconnu' => ['blue', null];
        yield 'injection' => ['dark"><script>', null];
        yield 'tableau' => [['dark'], null];
    }

    #[DataProvider('valeurs')]
    public function testSeulesLesValeursDeLaListeBlancheSontAcceptees(mixed $cookie, ?string $attendu): void
    {
        $requetes = new RequestStack();
        $requete = new Request();
        $requete->cookies->set(Theme::COOKIE_NAME, $cookie);
        $requetes->push($requete);

        self::assertSame($attendu, (new ThemeExtension($requetes))->theme());
    }

    public function testSansCookieOuSansRequeteLeThemeEstNul(): void
    {
        $requetes = new RequestStack();
        self::assertNull((new ThemeExtension($requetes))->theme());

        $requetes->push(new Request());
        self::assertNull((new ThemeExtension($requetes))->theme());
    }
}
