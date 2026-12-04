<?php

declare(strict_types=1);

namespace App\Shipping;

/**
 * Le pays de livraison n'appartient à aucune zone : la commande n'est pas livrable.
 */
final class UndeliverableCountryException extends \RuntimeException
{
    public static function forCountry(string $countryCode): self
    {
        return new self(\sprintf('Le pays « %s » n\'est pas livrable.', $countryCode));
    }
}
