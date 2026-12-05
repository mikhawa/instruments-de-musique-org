<?php

declare(strict_types=1);

namespace App\Order;

/**
 * Issue d'une demande d'annulation par le client.
 */
enum CancellationResult
{
    case Cancelled;
    case AlreadyCancelled;
    case NotCancellable;
}
