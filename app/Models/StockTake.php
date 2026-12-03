<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockTakeStatus;
use App\Exceptions\ImmutableRecordException;
use App\Traits\Auditable;
use App\Traits\BelongsToShop;
use Database\Factories\StockTakeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTake extends Model
{
    /** @use HasFactory<StockTakeFactory> */
    use Auditable, BelongsToShop, HasFactory;

    protected static function booted(): void
    {
        static::updating(function (self $model): void {
            $originalStatus = StockTakeStatus::tryFrom((string) $model->getRawOriginal('status'));
            if ($originalStatus !== null && ! $originalStatus->isOpen()) {
                throw new ImmutableRecordException(__('errors.stock_take_immutable'));
            }
        });

        static::deleting(function (self $model): void {
            $status = $model->status instanceof StockTakeStatus ? $model->status : StockTakeStatus::tryFrom((string) $model->status);
            if ($status !== null && ! $status->isOpen()) {
                throw new ImmutableRecordException(__('errors.stock_take_cannot_delete'));
            }
        });
    }

    protected $fillable = [
        'take_no',
        'status',
        'note',
        'started_by',
        'completed_by',
        'started_at',
        'completed_at',
        'cancelled_at',
        'total_gain_value',
        'total_loss_value',
        'counted_items_count',
        'adjusted_items_count',
    ];

    protected $casts = [
        'status' => StockTakeStatus::class,
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'total_gain_value' => 'decimal:2',
        'total_loss_value' => 'decimal:2',
        'counted_items_count' => 'integer',
        'adjusted_items_count' => 'integer',
    ];

    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTakeItem::class);
    }

    public function isOpen(): bool
    {
        $status = $this->status instanceof StockTakeStatus ? $this->status : StockTakeStatus::tryFrom((string) $this->status);

        return $status?->isOpen() ?? false;
    }
}
