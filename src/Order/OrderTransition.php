<?php

declare(strict_types=1);

namespace App\Order;

/**
 * Transitions du workflow « order_process » (noms identiques à ceux de config/packages/workflow.yaml).
 */
enum OrderTransition: string
{
    case Checkout = 'checkout';
    case Pay = 'pay';
    case Ship = 'ship';
    case Cancel = 'cancel';
    case Refund = 'refund';

    /**
     * Libellé français (administration, boutons).
     */
    public function label(): string
    {
        return match ($this) {
            self::Checkout => 'Valider la commande',
            self::Pay => 'Payer',
            self::Ship => 'Expédier',
            self::Cancel => 'Annuler',
            self::Refund => 'Rembourser',
        };
    }
}
