<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ADR 0006, étape 12 : garde-fous d'architecture du design (ressources externes, jetons de couleur,
 * thèmes, échappement, pages d'erreur, emails).
 */
final class DesignArchitectureTest extends TestCase
{
    /** Couleur CSS écrite en dur : hexadécimale ou notation fonctionnelle. */
    private const string COULEUR = '/#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{3,4})(?![\w-])|\b(?:rgba?|hsla?|hwb|oklab|oklch)\(/';

    /**
     * Exception unique : EasyAdmin a son propre mode sombre, `tokens.css` (lié à `data-theme` et au système)
     * ne peut pas y être importé. Chaque variable recopie un jeton de la charte (vérifié ci-dessous).
     *
     * @var list<array{string, string, string}> variable EasyAdmin, jeton, thème
     */
    private const array COULEURS_ADMIN = [
        ['--ea-primary', '--color-primary', 'light'],
        ['--ea-primary-foreground', '--color-on-primary', 'light'],
        ['--ea-primary', '--color-primary', 'dark'],
        ['--ea-primary-foreground', '--color-on-primary', 'dark'],
    ];

    /**
     * Sorties `|raw` autorisées dans les gabarits : aucune à ce jour. Toute entrée ajoutée ici doit
     * porter sur un contenu nettoyé ou produit par le dépôt, et être justifiée en commentaire.
     *
     * @var list<string>
     */
    private const array RAW_AUTORISES = [];

    /**
     * @return iterable<string, array{string}>
     */
    public static function fournisseursInterdits(): iterable
    {
        foreach ([
            'fonts.googleapis.com', 'fonts.gstatic.com', 'Material Symbols', 'material-symbols',
            'cdn.tailwindcss', 'tailwind', 'cdn.jsdelivr', 'unpkg.com',
        ] as $terme) {
            yield $terme => [$terme];
        }
    }

    #[DataProvider('fournisseursInterdits')]
    public function testAucunFournisseurExterneNiTailwind(string $terme): void
    {
        $fichiers = [...SourcesDesign::fichiers('templates'), ...SourcesDesign::fichiers('assets')];

        self::assertArrayHasKey('templates/layout/_skeleton.html.twig', $fichiers, 'Les gabarits doivent être parcourus.');
        self::assertArrayHasKey('assets/styles/app.css', $fichiers, 'Les feuilles de style doivent être parcourues.');
        self::assertSame([], SourcesDesign::occurrences($fichiers, '/'.preg_quote($terme, '/').'/i'), \sprintf('« %s » ne doit apparaître ni dans templates/ ni dans assets/.', $terme));
    }

    public function testAucunLienNiScriptDeGabaritNePointeVersUneUrlExterne(): void
    {
        $balises = [];
        foreach (SourcesDesign::fichiers('templates') as $chemin => $contenu) {
            // Le favicon en data: contient des chevrons entre guillemets : l'attribut entier est consommé.
            preg_match_all('/<(?:link|script)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', SourcesDesign::sansCommentairesTwig($contenu), $correspondances);
            foreach ($correspondances[0] as $balise) {
                $balises[] = $chemin.' : '.$balise;
            }
        }

        self::assertNotSame([], $balises, 'Au moins la balise du favicon doit être trouvée.');
        self::assertSame([], array_values((array) preg_grep('/\b(?:src|href)\s*=\s*["\']?\s*(?:https?:)?\/\//i', $balises)), 'Aucune ressource externe dans <link> ou <script>.');
    }

    public function testAucuneUrlExterneDansLesRessourcesDuSite(): void
    {
        // Exception : les OFL.txt sont des licences de polices (URL informatives, jamais chargées).
        $fichiers = array_filter(
            SourcesDesign::fichiers('assets'),
            static fn (string $chemin): bool => 1 !== preg_match('#^assets/fonts/[^/]+/OFL\.txt$#', $chemin),
            \ARRAY_FILTER_USE_KEY,
        );
        // L'espace de noms des SVG est un identifiant, pas une ressource.
        $fichiers = array_map(static fn (string $contenu): string => str_replace('xmlns="http://www.w3.org/2000/svg"', '', $contenu), $fichiers);

        self::assertArrayHasKey('assets/icons/cart.svg', $fichiers);
        self::assertSame([], SourcesDesign::occurrences($fichiers, '#https?://[^\s"\')]*|(?:url\(|@import\s)\s*["\']?//[^\s"\')]*#i'), 'Aucune URL externe dans assets/ (hors licences des polices).');
    }

    public function testAucuneRequeteReseauDansLesControleursStimulus(): void
    {
        $controleurs = SourcesDesign::fichiers('assets/controllers', '*.js');

        self::assertArrayHasKey('assets/controllers/theme_controller.js', $controleurs, 'ADR 0006 : la bascule de thème n\'émet aucune requête.');
        self::assertSame([], SourcesDesign::occurrences($controleurs, '/\bfetch\s*\(|XMLHttpRequest|sendBeacon/'), 'Les interactions passent par les composants Live, jamais par fetch() ni XMLHttpRequest.');
    }

    public function testAucuneCouleurEnDurHorsDesJetons(): void
    {
        $feuilles = SourcesDesign::fichiers('assets/styles', '*.css');
        self::assertArrayHasKey('assets/styles/components/buttons.css', $feuilles, 'Les sous-dossiers doivent être parcourus.');
        self::assertArrayHasKey('assets/styles/tokens.css', $feuilles);
        self::assertNotSame([], SourcesDesign::occurrences(array_intersect_key($feuilles, ['assets/styles/tokens.css' => true]), self::COULEUR), 'Le motif doit reconnaître les couleurs des jetons.');
        unset($feuilles['assets/styles/tokens.css'], $feuilles['assets/styles/admin.css']);
        $fichiers = array_map(SourcesDesign::sansCommentairesCss(...), $feuilles) + SourcesDesign::fichiers('assets/icons', '*.svg');

        self::assertSame([], SourcesDesign::occurrences($fichiers, self::COULEUR), 'Les couleurs passent par les variables de tokens.css (currentColor pour les icônes).');
    }

    public function testLaFeuilleAdminNeRecopieQueLesCouleursPrincipalesDesJetons(): void
    {
        $admin = SourcesDesign::sansCommentairesCss(SourcesDesign::lire('assets/styles/admin.css'));
        $blocs = [
            'light' => [$this->declarations($admin, '/:root\s*\{([^{}]*)\}/'), $this->jetons('light')],
            'dark' => [$this->declarations($admin, '/\.ea-dark-scheme\s*\{([^{}]*)\}/'), $this->jetons('dark')],
        ];

        foreach (self::COULEURS_ADMIN as [$variable, $jeton, $theme]) {
            [$declarees, $jetons] = $blocs[$theme];
            self::assertArrayHasKey($variable, $declarees);
            self::assertSame($jetons[$jeton], $declarees[$variable], \sprintf('%s (%s) doit recopier %s.', $variable, $theme, $jeton));
        }
        self::assertCount(\count(self::COULEURS_ADMIN), SourcesDesign::occurrences(['admin.css' => $admin], self::COULEUR), 'Aucune autre couleur en dur dans admin.css.');
    }

    public function testLesDeuxBlocsSombresDeclarentLesMemesVariablesEtValeurs(): void
    {
        $explicite = $this->jetons('dark');
        $systeme = $this->jetons('systeme');

        self::assertGreaterThan(30, \count($explicite), 'La palette sombre doit être lue.');
        ksort($explicite);
        ksort($systeme);
        self::assertSame($explicite, $systeme, 'Le bloc [data-theme="dark"] et le bloc prefers-color-scheme doivent être identiques.');
    }

    public function testLesThemesClairEtSombreDeclarentLesMemesVariables(): void
    {
        $clair = array_keys($this->jetons('light'));
        $sombre = array_keys($this->jetons('dark'));
        sort($clair);
        sort($sombre);

        self::assertSame($clair, $sombre, 'Un jeton défini dans un seul thème garderait sa valeur claire en mode sombre.');
    }

    public function testAucuneSortieNonEchappeeDansLesGabarits(): void
    {
        $gabarits = array_map(SourcesDesign::sansCommentairesTwig(...), SourcesDesign::fichiers('templates'));

        self::assertArrayHasKey('templates/bundles/EasyAdminBundle/flash_messages.html.twig', $gabarits);
        $trouves = [];
        foreach ($gabarits as $chemin => $code) {
            if (1 === preg_match('/\|\s*raw\b|\bautoescape\s+(?:false|off)\b|\bapply\s+raw\b/', $code)) {
                $trouves[] = $chemin;
            }
        }

        self::assertSame(self::RAW_AUTORISES, $trouves, 'Aucun |raw : contenus riches par |sanitize_html.');
    }

    public function testAucunStyleNiScriptEnLigneNiCouleurHorsDesEmails(): void
    {
        $gabarits = array_filter(
            array_map(SourcesDesign::sansCommentairesTwig(...), SourcesDesign::fichiers('templates')),
            // Exception : les clients de messagerie imposent les styles en ligne (contrôlés à part).
            static fn (string $chemin): bool => !str_starts_with($chemin, 'templates/emails/'),
            \ARRAY_FILTER_USE_KEY,
        );

        self::assertArrayHasKey('templates/base.html.twig', $gabarits);
        self::assertSame([], SourcesDesign::occurrences($gabarits, '/\sstyle\s*=|<style\b|<script\b|\b(?:bgcolor|fill|stroke|color)\s*=\s*["\']#/i'), 'La présentation appartient aux feuilles de style.');
    }

    /**
     * Un gestionnaire en ligne (onsubmit, onclick…) serait neutralisé par une CSP : la confirmation
     * d'une action partirait sans être demandée. Les balises Twig sont retirées avant la recherche
     * (`{% set online = … %}` n'est pas un attribut) ; les tableaux `attr` sont contrôlés à part.
     */
    public function testAucunGestionnaireDEvenementEnLigne(): void
    {
        $attribut = '/(?<=[\s"\'\/])on[a-z]+\s*=/i';
        $tableauAttr = '/[{,]\s*["\']?on(?:click|dblclick|submit|change|input|load|error|focus|blur|reset|key[a-z]+|mouse[a-z]+|pointer[a-z]+|touch[a-z]+)["\']?\s*:/i';

        self::assertSame(1, preg_match($attribut, '<form class="x" onsubmit="return false">'), 'Le motif doit reconnaître un gestionnaire.');
        self::assertSame(1, preg_match($tableauAttr, "{ attr: {onclick: 'x()'} }"), 'Le motif doit reconnaître un attribut passé par Twig.');

        $gabarits = array_map(SourcesDesign::sansCommentairesTwig(...), SourcesDesign::fichiers('templates'));
        self::assertArrayHasKey('templates/admin/action/post_csrf.html.twig', $gabarits);
        $sansTwig = array_map(static fn (string $code): string => (string) preg_replace('/\{\{.*?\}\}|\{%.*?%\}/s', ' ', $code), $gabarits);

        self::assertSame([], SourcesDesign::occurrences($sansTwig, $attribut), 'Les comportements passent par les scripts d\'assets/.');
        self::assertSame([], SourcesDesign::occurrences($gabarits, $tableauAttr), 'Aucun gestionnaire passé en attribut depuis Twig.');
    }

    public function testLesEmailsNUtilisentQueLaPaletteClaireSansRessourceDistante(): void
    {
        $emails = array_map(SourcesDesign::sansCommentairesTwig(...), SourcesDesign::fichiers('templates/emails'));
        $palette = array_map(strtolower(...), array_values($this->jetons('light')));

        self::assertArrayHasKey('templates/emails/_layout.html.twig', $emails);
        $couleurs = 0;
        foreach ($emails as $chemin => $code) {
            preg_match_all(self::COULEUR, $code, $correspondances);
            foreach ($correspondances[0] as $couleur) {
                ++$couleurs;
                self::assertContains(strtolower($couleur), $palette, \sprintf('%s : « %s » n\'est pas une couleur du thème clair.', $chemin, $couleur));
            }
        }
        self::assertGreaterThan(0, $couleurs);
        self::assertSame([], SourcesDesign::occurrences($emails, '/<link\b|<script\b|<img\b|@import|@font-face|url\(|var\(--|prefers-color-scheme|https?:\/\//i'), 'Email autonome, thème clair seulement, sans variable CSS ni ressource distante.');
    }

    /**
     * Pages d'erreur et layout réduit : une erreur 500 peut venir d'une base indisponible.
     */
    public function testLesGabaritsDErreurEtLeLayoutReduitNAppellentNiComposantNiRequete(): void
    {
        $erreurs = SourcesDesign::fichiers('templates/bundles/TwigBundle/Exception', '*.twig');
        self::assertGreaterThanOrEqual(3, \count($erreurs), 'error, error403 et error404 sont attendus.');
        $gabarits = $erreurs;
        foreach (['templates/layout/minimal.html.twig', 'templates/layout/_skeleton.html.twig', 'templates/layout/_footer.html.twig'] as $chemin) {
            $gabarits[$chemin] = SourcesDesign::lire($chemin);
            self::assertNotSame('', $gabarits[$chemin], $chemin);
        }
        $gabarits = array_map(SourcesDesign::sansCommentairesTwig(...), $gabarits);

        self::assertSame([], SourcesDesign::occurrences($gabarits, '/twig:|component\(|CartCounter|render\(|\|\s*raw\b|exception\./i'), 'Ni composant, ni menu, ni compteur, ni détail d\'exception.');
        unset($gabarits['templates/layout/_skeleton.html.twig']);
        self::assertSame([], SourcesDesign::occurrences($gabarits, '/exception(?!\/error)|app\./i'), 'Aucune variable d\'exception ni d\'application.');
    }

    /**
     * @param 'light'|'dark'|'systeme' $theme
     *
     * @return array<string, string> variables de couleur et `color-scheme` du bloc de tokens.css
     */
    private function jetons(string $theme): array
    {
        $motif = match ($theme) {
            'light' => '/:root,\s*:root\[data-theme="light"\]\s*\{([^{}]*)\}/',
            'dark' => '/(?<![,\s])\s*:root\[data-theme="dark"\]\s*\{([^{}]*)\}/',
            'systeme' => '/@media\s*\(prefers-color-scheme:\s*dark\)\s*\{\s*:root:not\(\[data-theme\]\)\s*\{([^{}]*)\}/',
        };

        return $this->declarations(SourcesDesign::sansCommentairesCss(SourcesDesign::lire('assets/styles/tokens.css')), $motif);
    }

    /**
     * @return array<string, string>
     */
    private function declarations(string $css, string $motifDuBloc): array
    {
        self::assertSame(1, preg_match_all($motifDuBloc, $css, $blocs), \sprintf('Un bloc et un seul doit correspondre à %s.', $motifDuBloc));
        preg_match_all('/([\w-]+)\s*:\s*([^;]+);/', $blocs[1][0], $paires, \PREG_SET_ORDER);
        $declarations = [];
        foreach ($paires as [, $propriete, $valeur]) {
            self::assertArrayNotHasKey($propriete, $declarations, \sprintf('« %s » est déclarée deux fois.', $propriete));
            $declarations[$propriete] = trim($valeur);
        }
        self::assertNotSame([], $declarations);

        return $declarations;
    }
}
