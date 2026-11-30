<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReturnStatus;
use App\Exceptions\ImmutableRecordException;
use App\Traits\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    use BelongsToShop, HasFactory;

    protected static function booted(): void
    {
        static::updating(function (self $model): void {
            $original = ReturnStatus::tryFrom((string) $model->getRawOriginal('status'));
            if ($original !== null && $original !== ReturnStatus::Pending) {
                throw new ImmutableRecordException(__('errors.purchase_return_immutable'));
            }
        });

        static::deleting(function (self $model): void {
            if ($model->status !== ReturnStatus::Pending) {
                throw new ImmutableRecordException(__('errors.purchase_return_cannot_delete'));
            }
        });
    }

    protected $fillable = [
        'purchase_id',
        'return_no',
        'status',
        'total',
        'reason',
        'processed_at',
        'processed_by',
        'idempotency_key',
    ];

    protected $casts = [
        'status' => ReturnStatus::class,
        'total' => 'decimal:2',
        'processed_at' => 'datetime',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReturnItem::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
