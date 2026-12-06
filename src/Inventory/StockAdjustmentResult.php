<?php

declare(strict_types=1);

namespace App\Inventory;

enum StockAdjustmentResult
{
    case Adjusted;
    case Unchanged;
    case StockChanged;
    case ProductGone;
}
