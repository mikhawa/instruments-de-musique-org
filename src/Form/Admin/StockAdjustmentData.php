<?php

declare(strict_types=1);

namespace App\Form\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Saisie de l'ajustement du stock : stock affiché à l'administrateur et nouveau stock voulu.
 */
final class StockAdjustmentData
{
    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $expectedStock = null;

    #[Assert\NotNull(message: 'Saisissez le nouveau stock.')]
    #[Assert\Range(min: 0, max: 1000000)]
    public ?int $newStock = null;
}
