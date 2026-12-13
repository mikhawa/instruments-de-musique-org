<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Affichage d'un taux de TVA stocké en points de base (aucun float) : 2100 -> « 21 % », 550 -> « 5,5 % ».
 * Virgule décimale, sans zéro inutile, espace insécable avant le signe %. Un taux négatif est refusé.
 */
final class VatRateExtension
{
    #[AsTwigFilter('vat_rate')]
    public function format(int $basisPoints): string
    {
        if ($basisPoints < 0) {
            throw new \InvalidArgumentException(\sprintf('Un taux de TVA ne peut pas être négatif (%d points de base).', $basisPoints));
        }

        $decimals = rtrim(\sprintf('%02d', $basisPoints % 100), '0');

        return \sprintf("%d%s\u{00A0}%%", intdiv($basisPoints, 100), '' === $decimals ? '' : ','.$decimals);
    }
}
