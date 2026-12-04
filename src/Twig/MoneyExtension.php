<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formatage monétaire à partir de centimes entiers (aucun float) : 1999 -> « 19,99 € ».
 */
final class MoneyExtension
{
    #[AsTwigFilter('money')]
    public function format(?int $amountInCents): string
    {
        $amountInCents ??= 0;
        $sign = $amountInCents < 0 ? '-' : '';
        $abs = abs($amountInCents);

        return \sprintf(
            "%s%s,%02d\u{00A0}€",
            $sign,
            number_format(intdiv($abs, 100), 0, '', "\u{202F}"),
            $abs % 100,
        );
    }
}
