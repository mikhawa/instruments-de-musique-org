<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use Symfony\Component\Finder\Finder;

/**
 * Outil des tests d'architecture : parcourt `src/` et ignore les commentaires (un commentaire qui
 * explique « jamais de MoneyType » ne doit pas faire échouer le garde-fou).
 */
final class CodeSource
{
    /**
     * @param string $sousDossier sous-dossier de src/ (vide = tout src/)
     *
     * @return list<string> chemins relatifs à src/ des fichiers dont le code (hors commentaires) contient le motif
     */
    public static function fichiersContenant(string $motif, string $sousDossier = ''): array
    {
        return self::fichiersCorrespondant(static fn (string $code): bool => str_contains($code, $motif), $sousDossier);
    }

    /**
     * @return list<string>
     */
    public static function fichiersCorrespondantA(string $expressionRationnelle, string $sousDossier = ''): array
    {
        return self::fichiersCorrespondant(static fn (string $code): bool => 1 === preg_match($expressionRationnelle, $code), $sousDossier);
    }

    /**
     * @param callable(string): bool $predicat
     *
     * @return list<string>
     */
    private static function fichiersCorrespondant(callable $predicat, string $sousDossier): array
    {
        $racine = \dirname(__DIR__, 3).'/src';
        $dossier = '' === $sousDossier ? $racine : $racine.'/'.$sousDossier;
        $trouves = [];
        foreach ((new Finder())->files()->in($dossier)->name('*.php') as $fichier) {
            if ($predicat(self::sansCommentaires($fichier->getContents()))) {
                $trouves[] = ('' === $sousDossier ? '' : $sousDossier.'/').$fichier->getRelativePathname();
            }
        }
        sort($trouves);

        return $trouves;
    }

    public static function sansCommentaires(string $source): string
    {
        $code = '';
        foreach (token_get_all($source) as $jeton) {
            if (\is_array($jeton)) {
                if (\in_array($jeton[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= $jeton[1];
            } else {
                $code .= $jeton;
            }
        }

        return $code;
    }
}
