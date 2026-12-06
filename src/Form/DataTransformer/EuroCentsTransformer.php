<?php

declare(strict_types=1);

namespace App\Form\DataTransformer;

use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;

/**
 * Montant saisi en euros (« 19,99 ») <-> centimes entiers (1999), sans aucune opération flottante.
 *
 * @implements DataTransformerInterface<mixed, mixed>
 */
final class EuroCentsTransformer implements DataTransformerInterface
{
    public function transform(mixed $value): string
    {
        if (null === $value || '' === $value) {
            return '';
        }
        if (!\is_int($value)) {
            throw new TransformationFailedException('Un nombre entier de centimes est attendu.');
        }

        return \sprintf('%d,%02d', intdiv($value, 100), $value % 100);
    }

    public function reverseTransform(mixed $value): ?int
    {
        if (null === $value) {
            return null;
        }
        $saisie = (string) preg_replace('/\s+/u', '', (string) $value);
        if ('' === $saisie) {
            return null;
        }
        if (1 !== preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/', $saisie, $m)) {
            throw new TransformationFailedException('Montant invalide.');
        }

        $decimales = str_pad($m[2] ?? '', 2, '0');

        return (int) $m[1] * 100 + (int) $decimales;
    }
}
