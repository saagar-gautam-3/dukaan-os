<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;

class StockTakeCompletionException extends InvalidArgumentException
{
    public static function noCounts(): self
    {
        return new self(__('errors.stock_take_no_counts'));
    }

    public static function notCounting(): self
    {
        return new self(__('errors.stock_take_not_counting'));
    }

    public static function alreadyCompleted(): self
    {
        return new self(__('errors.stock_take_already_completed'));
    }

    public static function cancelled(): self
    {
        return new self(__('errors.stock_take_cancelled'));
    }

    /** @param array<int, string> $productNames */
    public static function negativeStock(array $productNames): self
    {
        return new self(__('errors.stock_take_negative_stock', [
            'products' => implode(', ', $productNames),
        ]));
    }

    public static function noWarehouse(): self
    {
        return new self(__('errors.stock_take_no_warehouse'));
    }
}
