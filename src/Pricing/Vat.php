<?php

declare(strict_types=1);

namespace App\Pricing;

/**
 * Règles de calcul de la TVA : classe pure, arithmétique entière uniquement (aucun float).
 * Les taux sont exprimés en points de base (2100 = 21 %), les montants en centimes (toujours >= 0).
 */
final class Vat
{
    private function __construct()
    {
    }

    /**
     * TVA d'un montant HT, arrondie au centime (demi supérieur).
     * Exemple : 1999 à 2100 -> 420.
     */
    public static function amount(int $amountExclVatInCents, int $rateBasisPoints): int
    {
        return intdiv($amountExclVatInCents * $rateBasisPoints + 5000, 10000);
    }

    /**
     * Ventile le port HT au prorata du HT de chaque taux (méthode du plus grand reste).
     * Les centimes résiduels vont aux plus grands restes ; à égalité, au taux le plus élevé.
     * La somme des parts vaut exactement le port ; les parts nulles ne sont pas retournées.
     *
     * @param array<int, int> $baseExclVatByRate HT des lignes, indexé par taux (points de base)
     *
     * @return array<int, int> part de port HT, indexée par taux (points de base)
     */
    public static function splitShipping(int $shippingExclVatInCents, array $baseExclVatByRate): array
    {
        $totalBase = array_sum($baseExclVatByRate);
        if ($shippingExclVatInCents <= 0 || $totalBase <= 0) {
            return [];
        }

        $parts = [];
        $remainders = [];
        $allocated = 0;
        foreach ($baseExclVatByRate as $rate => $base) {
            $product = $shippingExclVatInCents * $base;
            $parts[$rate] = intdiv($product, $totalBase);
            $remainders[$rate] = $product % $totalBase;
            $allocated += $parts[$rate];
        }

        $rates = array_keys($baseExclVatByRate);
        usort($rates, static fn (int $a, int $b): int => [$remainders[$b], $b] <=> [$remainders[$a], $a]);

        $residual = $shippingExclVatInCents - $allocated;
        foreach ($rates as $rate) {
            if ($residual <= 0) {
                break;
            }
            ++$parts[$rate];
            --$residual;
        }

        $parts = array_filter($parts, static fn (int $part): bool => $part > 0);
        krsort($parts);

        return $parts;
    }
}
