<?php

declare(strict_types=1);

namespace App\Shipping;

/**
 * Transporteur d'un colis.
 */
enum Carrier: string
{
    case Bpost = 'bpost';
    case PostNL = 'postnl';
    case Dhl = 'dhl';
    case Ups = 'ups';
    case Colissimo = 'colissimo';
    case MondialRelay = 'mondial_relay';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Bpost => 'bpost',
            self::PostNL => 'PostNL',
            self::Dhl => 'DHL',
            self::Ups => 'UPS',
            self::Colissimo => 'Colissimo',
            self::MondialRelay => 'Mondial Relay',
            self::Other => 'Autre transporteur',
        };
    }

    /**
     * URL de suivi du colis ; null pour tous les transporteurs à l'étape 11 (question ouverte).
     * Quand une URL sera ajoutée, le numéro devra passer par `rawurlencode()`.
     */
    public function trackingUrl(string $number): ?string // @phpstan-ignore return.unusedType (URLs à ajouter ensuite)
    {
        return null;
    }
}
