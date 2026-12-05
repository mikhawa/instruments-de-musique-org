<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Issue du traitement d'un PaymentResult (aucune exception pour ces cas attendus).
 */
enum PaymentOutcome
{
    case Paid;
    case AlreadyPaid;
    case Declined;
    /** Rupture constatée au paiement : la commande est annulée d'office. */
    case OutOfStock;
    case NotPayable;
    case Cancelled;
    case AlreadyCancelled;
    case NotCancellable;
    case UnknownOrder;
}
