<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\StockTakeStatus;
use App\Models\Shop;
use App\Models\StockTake;
use App\Models\User;
use App\Support\AuditTrail;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CancelStockTake
{
    public function handle(StockTake $take, User|int|null $user = null): StockTake
    {
        return $this->execute($take, $user);
    }

    public function execute(StockTake $take, User|int|null $user = null): StockTake
    {
        if ($user instanceof User) {
            $actor = $user;
        } elseif (is_int($user)) {
            $actor = User::findOrFail($user);
        } else {
            $actor = auth()->user();
        }

        if (! $actor instanceof User) {
            throw new InvalidArgumentException(__('errors.tenant_context_missing'));
        }

        if (TenantContext::has() && (int) TenantContext::getShopId() !== (int) $take->shop_id) {
            throw new InvalidArgumentException(__('errors.tenant_context_missing'));
        }

        $shop = Shop::findOrFail($take->shop_id);

        return TenantContext::runAs($shop, function () use ($take, $actor): StockTake {
            return DB::transaction(function () use ($take, $actor): StockTake {
                /** @var StockTake $lockedTake */
                $lockedTake = StockTake::where('id', $take->id)->lockForUpdate()->firstOrFail();

                if (! $lockedTake->isOpen()) {
                    throw new InvalidArgumentException(__('errors.stock_take_not_open'));
                }

                $previousStatus = $lockedTake->status->value;

                $lockedTake->status = StockTakeStatus::Cancelled;
                $lockedTake->cancelled_at = now();
                $lockedTake->save();

                AuditTrail::record($lockedTake, $actor->id, 'stock_take_cancelled', [
                    'status' => $previousStatus,
                ], [
                    'status' => StockTakeStatus::Cancelled->value,
                    'cancelled_at' => $lockedTake->cancelled_at?->toISOString(),
                ]);

                return $lockedTake;
            });
        });
    }
}
