<?php

declare(strict_types=1);

/**
 * Génère les images placeholder de la démo (fond coloré + nom) avec GD, dans fixtures/images/{families,instruments,products}/.
 *
 * Usage : docker compose exec php php fixtures/generer-images.php
 * Les images sont versionnées ; la story de démo les copie dans public/uploads/ au chargement des fixtures.
 * Relancer ce script uniquement si le catalogue (src/Story/DemoCatalogue.php) change.
 */

use App\Story\DemoCatalogue;

require dirname(__DIR__).'/vendor/autoload.php';

function genererImage(string $fichier, string $texte, int $teinte): void
{
    $largeur = 400;
    $hauteur = 300;
    $image = imagecreatetruecolor($largeur, $hauteur);

    // Teinte (0-359) convertie en RVB sombre, fond uni.
    $h = $teinte / 60;
    $x = (int) round(90 * (1 - abs(fmod($h, 2) - 1)));
    [$r, $g, $b] = match ((int) floor($h) % 6) {
        0 => [140, 50 + $x, 50],
        1 => [140 - $x, 140, 50],
        2 => [50, 140, 50 + $x],
        3 => [50, 140 - $x, 140],
        4 => [50 + $x, 50, 140],
        default => [140, 50, 140 - $x],
    };
    imagefill($image, 0, 0, (int) imagecolorallocate($image, $r, $g, $b));
    $blanc = (int) imagecolorallocate($image, 255, 255, 255);

    // Police GD intégrée (ISO-8859-1) : texte à la ligne, centré.
    $texte = (string) iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $texte);
    $lignes = explode("\n", wordwrap($texte, 30, "\n", true));
    $y = (int) (($hauteur - count($lignes) * 18) / 2);
    foreach ($lignes as $ligne) {
        imagestring($image, 5, (int) (($largeur - strlen($ligne) * 9) / 2), $y, $ligne, $blanc);
        $y += 18;
    }

    imagepng($image, $fichier, 9);
}

$racine = __DIR__.'/images';
foreach (['families', 'instruments', 'products'] as $dossier) {
    if (!is_dir($racine.'/'.$dossier)) {
        mkdir($racine.'/'.$dossier, 0o755, true);
    }
}

$i = 0;
foreach (DemoCatalogue::families() as $famille) {
    genererImage($racine.'/families/'.$famille['slug'].'.png', $famille['name'], ($i++ * 55) % 360);
    foreach ($famille['instruments'] as $instrument) {
        genererImage($racine.'/instruments/'.$instrument['slug'].'.png', $instrument['name'], ($i++ * 37) % 360);
    }
}
foreach (DemoCatalogue::products() as $produit) {
    genererImage($racine.'/products/'.$produit['slug'].'.png', $produit['name'], ($i++ * 29) % 360);
}

echo $i, " images générées dans fixtures/images/\n";
