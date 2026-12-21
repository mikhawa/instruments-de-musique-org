<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lot 9 de l'étape 12 : une erreur 500 peut venir d'une base indisponible ; les gabarits d'erreur et le layout
 * réduit n'appellent donc ni menu, ni compteur de panier, ni composant, et n'affichent rien sans échappement.
 */
final class PagesErreurSansComposantTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function gabarits(): iterable
    {
        foreach ([
            'templates/bundles/TwigBundle/Exception/error.html.twig',
            'templates/bundles/TwigBundle/Exception/error403.html.twig',
            'templates/bundles/TwigBundle/Exception/error404.html.twig',
            'templates/layout/minimal.html.twig',
            'templates/layout/_footer.html.twig',
        ] as $chemin) {
            yield $chemin => [$chemin];
        }
    }

    #[DataProvider('gabarits')]
    public function testLeGabaritNAppelleAucunComposantNiRequete(string $chemin): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3).'/'.$chemin);
        // Les commentaires Twig expliquent justement ces interdits : on ne contrôle que le code.
        $code = (string) preg_replace('/\{#.*?#\}/s', '', $source);

        self::assertNotSame('', $source);
        self::assertStringNotContainsString('twig:Menu', $code);
        self::assertStringNotContainsString('component(', $code);
        self::assertStringNotContainsString('CartCounter', $code);
        self::assertStringNotContainsString('|raw', $code);
        self::assertStringNotContainsString('exception', $code);
    }
}
