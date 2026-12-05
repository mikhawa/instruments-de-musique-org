<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Issue d'un paiement telle que rapportée par la passerelle.
 */
enum PaymentStatus: string
{
    case Succeeded = 'succeeded';
    case Declined = 'declined';
    case Abandoned = 'abandoned';
}
