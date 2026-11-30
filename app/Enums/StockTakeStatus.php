<?php

declare(strict_types=1);

namespace App\Enums;

enum StockTakeStatus: string
{
    case Draft = 'draft';
    case Counting = 'counting';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('stock_takes.status_draft'),
            self::Counting => __('stock_takes.status_counting'),
            self::Completed => __('stock_takes.status_completed'),
            self::Cancelled => __('stock_takes.status_cancelled'),
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Draft || $this === self::Counting;
    }
}
