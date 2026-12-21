<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Lot 9 de l'étape 12 : les gabarits d'erreur se rendent sans requête, sans composant et sans détail technique.
 */
final class PagesErreurTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function gabarits(): iterable
    {
        yield '404' => ['@Twig/Exception/error404.html.twig', 404, 'Page introuvable'];
        yield '403' => ['@Twig/Exception/error403.html.twig', 403, 'Accès refusé'];
        yield '500' => ['@Twig/Exception/error.html.twig', 500, 'Une erreur est survenue'];
        yield '503' => ['@Twig/Exception/error.html.twig', 503, 'Une erreur est survenue'];
    }

    #[DataProvider('gabarits')]
    public function testLeGabaritSeRendSansDetailTechnique(string $gabarit, int $code, string $titre): void
    {
        self::bootKernel();
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        $html = $twig->render($gabarit, ['status_code' => $code, 'status_text' => 'Texte technique']);

        self::assertStringContainsString('<h1 class="error-title">'.$titre.'</h1>', $html);
        self::assertSame(1, substr_count($html, '<h1'));
        self::assertStringContainsString((string) $code, $html);
        self::assertStringContainsString('href="/"', $html);
        self::assertStringContainsString('href="/produits"', $html);
        self::assertStringNotContainsString('site-nav', $html);
        self::assertStringNotContainsString('Texte technique', $html);
        self::assertStringNotContainsString('Stack trace', $html);
        self::assertStringNotContainsString('Exception', $html);
    }
}
