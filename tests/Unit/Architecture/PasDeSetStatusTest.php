<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Règle CLAUDE.md §4.4 : le statut d'une commande ne change que par le workflow, jamais par un appel direct à setStatus().
 * Seule la déclaration de la méthode dans Order.php est permise (elle ne contient pas « ->setStatus( »).
 */
final class PasDeSetStatusTest extends TestCase
{
    public function testAucunAppelDirectASetStatusDansSrc(): void
    {
        $fautifs = [];
        foreach ((new Finder())->files()->in(\dirname(__DIR__, 3).'/src')->name('*.php') as $fichier) {
            if (str_contains($fichier->getContents(), '->setStatus(')) {
                $fautifs[] = $fichier->getRelativePathname();
            }
        }

        self::assertSame([], $fautifs, 'Ces fichiers appellent ->setStatus( : passer par App\Order\OrderWorkflow.');
    }

    public function testLaDeclarationDeSetStatusExisteToujoursDansOrder(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 3).'/src/Entity/Order.php');

        self::assertStringContainsString('function setStatus(', $source, 'Le garde-fou est inutile si la méthode a disparu : à réévaluer.');
    }
}
