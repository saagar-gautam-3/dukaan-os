<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StockTakeStatus;
use App\Models\StockTake;
use App\Models\StockTakeItem;
use App\Models\User;

class StockTakePolicy extends TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->checkPermission($user, 'stock.take');
    }

    public function view(User $user, StockTake|StockTakeItem $model): bool
    {
        return $this->checkTenantAndPermission($user, $model, 'stock.take');
    }

    public function create(User $user): bool
    {
        return $this->checkPermission($user, 'stock.take');
    }

    public function start(User $user): bool
    {
        return $this->checkPermission($user, 'stock.take');
    }

    public function update(User $user, StockTake|StockTakeItem $model): bool
    {
        if ($model instanceof StockTake && ! $model->isOpen()) {
            return false;
        }

        return $this->checkTenantAndPermission($user, $model, 'stock.take');
    }

    public function record(User $user, StockTake $model): bool
    {
        if (! $model->isOpen()) {
            return false;
        }

        return $this->checkTenantAndPermission($user, $model, 'stock.take');
    }

    public function recordCount(User $user, StockTake $model): bool
    {
        return $this->record($user, $model);
    }

    public function cancel(User $user, StockTake $model): bool
    {
        if (! $model->isOpen()) {
            return false;
        }

        return $this->checkTenantAndPermission($user, $model, 'stock.take');
    }

    public function complete(User $user, StockTake $model): bool
    {
        if ($model->status !== StockTakeStatus::Counting) {
            return false;
        }

        return $this->checkTenantAndPermission($user, $model, 'stock.take');
    }

    public function delete(User $user, StockTake|StockTakeItem $model): bool
    {
        if ($model instanceof StockTake && ! $model->isOpen()) {
            return false;
        }

        if ($model instanceof StockTakeItem) {
            $status = $model->stockTake?->status;
            $isOpen = $status instanceof StockTakeStatus ? $status->isOpen() : StockTakeStatus::tryFrom((string) $status)?->isOpen() ?? true;
            if (! $isOpen) {
                return false;
            }
        }

        return $this->checkTenantAndPermission($user, $model, 'stock.take');
    }
}
