<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Actions\Udhar\AddSupplierLedgerEntry;
use App\Enums\LedgerEntryType;
use App\Enums\MovementType;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnStatus;
use App\Models\IdempotencyKey;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\DocumentSequenceService;
use App\Support\AuditTrail;
use App\Support\Money;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ReturnPurchase
{
    private const ALLOWED_REASONS = ['damaged', 'wrong_item', 'expired', 'excess', 'other'];

    public function __construct(
        protected AddSupplierLedgerEntry $addSupplierLedgerEntry,
        protected DocumentSequenceService $documentSequenceService,
    ) {}

    public function handle(Purchase $purchase, int $processedById, array $returnItems, string $reason = '', string|array|null $idempotency = null): PurchaseReturn
    {
        return $this->execute($purchase, $processedById, $returnItems, $reason, $idempotency);
    }

    public function execute(Purchase $purchase, ?int $processedById = null, array $returnItems = [], string $reason = '', string|array|null $idempotency = null): PurchaseReturn
    {
        $processedById = $processedById ?? (int) (auth()->id() ?? 0);

        if (is_array($idempotency)) {
            $idempotency = $idempotency['idempotency_key'] ?? $idempotency['idempotencyKey'] ?? null;
        }

        if (trim($reason) === '' || ! in_array($reason, self::ALLOWED_REASONS, true)) {
            throw new InvalidArgumentException(__('errors.purchase_return_reason_required'));
        }

        $normalised = [];
        foreach ($returnItems as $returnItem) {
            $purchaseItemId = $returnItem['purchase_item_id'] ?? $returnItem['purchase_itemId'] ?? $returnItem['item_id'] ?? $returnItem['id'] ?? null;
            $qty = (string) ($returnItem['quantity'] ?? '0');
            if ($purchaseItemId === null) {
                throw new InvalidArgumentException(__('errors.purchase_return_item_required'));
            }
            if (Money::compare($qty, '0', 3) <= 0) {
                continue;
            }
            $normalised[] = [
                'purchase_item_id' => (int) $purchaseItemId,
                'quantity' => $qty,
            ];
        }

        if ($normalised === []) {
            throw new InvalidArgumentException(__('errors.purchase_return_item_required'));
        }

        $shop = TenantContext::shop();

        // Idempotency short-circuit
        if ($idempotency !== null) {
            $existing = IdempotencyKey::where('shop_id', $shop->id)
                ->where('key', $idempotency)
                ->where('action', 'purchase_return')
                ->first();

            if ($existing) {
                return PurchaseReturn::findOrFail($existing->result_id);
            }
        }

        if (! $purchase->isPosted()) {
            throw new InvalidArgumentException(__('errors.posted_purchase_required_for_return'));
        }

        return DB::transaction(function () use ($purchase, $processedById, $normalised, $reason, $shop, $idempotency) {
            $purchase = Purchase::where('id', $purchase->id)->lockForUpdate()->firstOrFail();
            $purchase->loadMissing('items.product', 'warehouse', 'supplier');

            if ($purchase->status !== PurchaseStatus::Posted) {
                throw new InvalidArgumentException(__('errors.posted_purchase_required_for_return'));
            }

            $warehouse = $purchase->warehouse;
            if (! $warehouse) {
                throw new RuntimeException(__('errors.warehouse_not_configured'));
            }
            $warehouseId = (int) $warehouse->id;

            $purchaseItems = $purchase->items->keyBy('id');

            $productIds = [];
            $itemPlans = [];
            foreach ($normalised as $ri) {
                $pi = $purchaseItems->get($ri['purchase_item_id']);
                if (! $pi) {
                    throw new InvalidArgumentException(__('errors.purchase_item_not_found', ['id' => $ri['purchase_item_id']]));
                }
                $productIds[] = (int) $pi->product_id;
                $itemPlans[] = ['purchase_item' => $pi, 'quantity' => $ri['quantity']];
            }
            $productIds = array_values(array_unique($productIds));
            sort($productIds);

            if ($productIds !== []) {
                Product::withoutGlobalScopes()
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            // Validate max returnable and stock
            foreach ($itemPlans as $plan) {
                /** @var PurchaseItem $pi */
                $pi = $plan['purchase_item'];
                $product = $pi->product;
                $returnQty = (string) $plan['quantity'];

                $alreadyReturnedQty = PurchaseReturnItem::where('shop_id', $shop->id)
                    ->whereHas('purchaseReturn', fn ($q) => $q->where('purchase_id', $purchase->id))
                    ->where('purchase_item_id', $pi->id)
                    ->sum('quantity');
                $alreadyReturned = (string) $alreadyReturnedQty;
                $maxReturnable = Money::subtract((string) $pi->quantity, $alreadyReturned, 3);
                if (Money::compare($returnQty, $maxReturnable, 3) > 0) {
                    throw new InvalidArgumentException(__('errors.purchase_return_exceeds_quantity', [
                        'requested' => $returnQty,
                        'maximum' => $maxReturnable,
                        'id' => $pi->id,
                    ]));
                }

                if ($product->track_stock) {
                    $balance = StockBalance::where('shop_id', $shop->id)
                        ->where('warehouse_id', $warehouseId)
                        ->where('product_id', $pi->product_id)
                        ->lockForUpdate()
                        ->first();

                    $currentQty = $balance ? (string) $balance->quantity : '0.000';
                    if (Money::compare($currentQty, $returnQty, 3) < 0) {
                        throw new InvalidArgumentException(__('errors.insufficient_product_stock', ['name' => $product->name]));
                    }
                }
            }

            $supplier = null;
            if ($purchase->supplier_id !== null) {
                $supplier = Supplier::where('id', $purchase->supplier_id)->lockForUpdate()->first();
            }

            $returnTotal = '0.00';
            $itemsToCreate = [];

            foreach ($itemPlans as $plan) {
                /** @var PurchaseItem $pi */
                $pi = $plan['purchase_item'];
                $product = $pi->product;
                $returnQty = (string) $plan['quantity'];
                $unitCost = (string) $pi->unit_cost;

                $lineAmount = Money::multiply($unitCost, $returnQty, 2);
                $returnTotal = Money::add($returnTotal, $lineAmount, 2);

                if ($product->track_stock) {
                    $balance = StockBalance::where('shop_id', $shop->id)
                        ->where('warehouse_id', $warehouseId)
                        ->where('product_id', $pi->product_id)
                        ->lockForUpdate()
                        ->first();

                    if ($balance) {
                        $balance->quantity = Money::subtract((string) $balance->quantity, $returnQty, 3);
                        $balance->save();
                    }

                    StockMovement::create([
                        'shop_id' => $shop->id,
                        'warehouse_id' => $warehouseId,
                        'product_id' => $pi->product_id,
                        'movement_type' => MovementType::PurchaseReturn->value,
                        'quantity' => Money::multiply($returnQty, '-1', 3),
                        'unit_cost' => $unitCost,
                        'reference_type' => Purchase::class,
                        'reference_id' => $purchase->id,
                        'notes' => "Purchase return for purchase #{$purchase->purchase_no}: {$reason}",
                        'created_by' => $processedById,
                    ]);
                }

                $itemsToCreate[] = [
                    'shop_id' => $shop->id,
                    'purchase_item_id' => $pi->id,
                    'product_id' => $pi->product_id,
                    'quantity' => $returnQty,
                    'unit_cost' => $unitCost,
                    'return_amount' => $lineAmount,
                ];
            }

            $returnNo = $this->documentSequenceService->nextNumber($shop->id, 'PRET');

            $purchaseReturn = PurchaseReturn::create([
                'purchase_id' => $purchase->id,
                'return_no' => $returnNo,
                'status' => ReturnStatus::Completed,
                'total' => $returnTotal,
                'reason' => $reason,
                'processed_at' => now(),
                'processed_by' => $processedById,
                'idempotency_key' => $idempotency,
            ]);

            foreach ($itemsToCreate as &$item) {
                $item['purchase_return_id'] = $purchaseReturn->id;
            }
            $purchaseReturn->items()->createMany($itemsToCreate);

            if ($supplier) {
                $this->addSupplierLedgerEntry->handle($supplier, [
                    'entry_type' => LedgerEntryType::PurchaseReturnCredit,
                    'credit' => $returnTotal,
                    'reference_type' => 'purchase_return',
                    'reference_id' => $purchaseReturn->id,
                    'notes' => "Purchase return {$purchaseReturn->return_no} for purchase #{$purchase->purchase_no}",
                    'created_by' => $processedById,
                ]);
            }

            if ($idempotency !== null) {
                IdempotencyKey::create([
                    'shop_id' => $shop->id,
                    'user_id' => $processedById,
                    'key' => $idempotency,
                    'action' => 'purchase_return',
                    'result_id' => $purchaseReturn->id,
                    'result_type' => 'purchase_return',
                ]);
            }

            AuditTrail::record($purchaseReturn, $processedById, 'purchase_returned', [
                'purchase_id' => $purchase->id,
            ], [
                'return_no' => $purchaseReturn->return_no,
                'status' => $purchaseReturn->status->value,
                'total' => $purchaseReturn->total,
                'reason' => $purchaseReturn->reason,
            ]);

            return $purchaseReturn;
        });
    }
}
