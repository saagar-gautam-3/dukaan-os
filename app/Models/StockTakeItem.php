<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockTakeStatus;
use App\Exceptions\ImmutableRecordException;
use App\Traits\BelongsToShop;
use Database\Factories\StockTakeItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTakeItem extends Model
{
    /** @use HasFactory<StockTakeItemFactory> */
    use BelongsToShop, HasFactory;

    protected static function booted(): void
    {
        static::updating(function (self $model): void {
            $status = $model->stockTake?->status;
            $status = $status instanceof StockTakeStatus ? $status : StockTakeStatus::tryFrom((string) $status);
            if ($status !== null && ! $status->isOpen()) {
                throw new ImmutableRecordException(__('errors.stock_take_items_immutable'));
            }
        });

        static::deleting(function (self $model): void {
            $status = $model->stockTake?->status;
            $status = $status instanceof StockTakeStatus ? $status : StockTakeStatus::tryFrom((string) $status);
            if ($status !== null && ! $status->isOpen()) {
                throw new ImmutableRecordException(__('errors.stock_take_items_cannot_delete'));
            }
        });
    }

    protected $fillable = [
        'stock_take_id',
        'product_id',
        'system_qty',
        'counted_qty',
        'difference',
        'unit_cost',
        'adjusted_at',
        'adjustment_movement_id',
    ];

    protected $casts = [
        'system_qty' => 'decimal:3',
        'counted_qty' => 'decimal:3',
        'difference' => 'decimal:3',
        'unit_cost' => 'decimal:2',
        'adjusted_at' => 'datetime',
        'adjustment_movement_id' => 'integer',
    ];

    public function stockTake(): BelongsTo
    {
        return $this->belongsTo(StockTake::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
