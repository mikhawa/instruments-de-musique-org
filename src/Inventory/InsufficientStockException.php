<?php

declare(strict_types=1);

namespace App\Inventory;

/**
 * Filet de sécurité de la décrémentation du stock : ne se produit pas après lockAndFindShortages().
 */
final class InsufficientStockException extends \RuntimeException
{
}
