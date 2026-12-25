<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use Symfony\Component\Finder\Finder;

/**
 * Outil des tests d'architecture du design (pendant de CodeSource pour `templates/` et `assets/`) :
 * lit les fichiers texte, hors `assets/vendor/` (bibliothèques tierces téléchargées par AssetMapper).
 */
final class SourcesDesign
{
    private const array EXTENSIONS = ['*.twig', '*.css', '*.js', '*.json', '*.svg', '*.txt'];

    /**
     * @param string $dossier    chemin relatif à la racine du projet (ex. « assets/styles »)
     * @param string $expression motif de nom de fichier facultatif (ex. « *.css »)
     *
     * @return array<string, string> contenu indexé par le chemin relatif à la racine, trié
     */
    public static function fichiers(string $dossier, ?string $expression = null): array
    {
        $recherche = (new Finder())->files()->in(self::racine().'/'.$dossier)->name($expression ?? self::EXTENSIONS);
        $fichiers = [];
        foreach ($recherche as $fichier) {
            $chemin = $dossier.'/'.str_replace('\\', '/', $fichier->getRelativePathname());
            if (str_starts_with($chemin, 'assets/vendor/')) {
                continue;
            }
            $fichiers[$chemin] = $fichier->getContents();
        }
        ksort($fichiers);

        return $fichiers;
    }

    public static function lire(string $chemin): string
    {
        return (string) file_get_contents(self::racine().'/'.$chemin);
    }

    public static function sansCommentairesTwig(string $source): string
    {
        return (string) preg_replace('/\{#.*?#\}/s', '', $source);
    }

    public static function sansCommentairesCss(string $source): string
    {
        return (string) preg_replace('#/\*.*?\*/#s', '', $source);
    }

    /**
     * @param array<string, string> $fichiers
     *
     * @return list<string> « chemin : extrait » pour chaque occurrence du motif
     */
    public static function occurrences(array $fichiers, string $expressionRationnelle): array
    {
        $trouvees = [];
        foreach ($fichiers as $chemin => $contenu) {
            preg_match_all($expressionRationnelle, $contenu, $correspondances);
            foreach ($correspondances[0] as $extrait) {
                $trouvees[] = $chemin.' : '.$extrait;
            }
        }

        return $trouvees;
    }

    private static function racine(): string
    {
        return \dirname(__DIR__, 3);
    }
}
