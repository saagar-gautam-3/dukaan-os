<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();

            $table->foreignId('purchase_id');
            $table->foreign(['shop_id', 'purchase_id'])
                ->references(['shop_id', 'id'])
                ->on('purchases')
                ->restrictOnDelete();

            $table->string('return_no');
            $table->string('status', 20)->default('pending');
            $table->decimal('total', 14, 2)->default('0.00');
            $table->text('reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 64)->nullable();

            $table->timestamps();

            $table->unique(['shop_id', 'return_no']);
            $table->index(['shop_id', 'purchase_id']);
            $table->index(['shop_id', 'status']);
            $table->unique(['shop_id', 'id']);
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();

            $table->foreignId('purchase_return_id');
            $table->foreign(['shop_id', 'purchase_return_id'])
                ->references(['shop_id', 'id'])
                ->on('purchase_returns')
                ->cascadeOnDelete();

            $table->foreignId('purchase_item_id')->constrained('purchase_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();

            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 14, 2);
            $table->decimal('return_amount', 14, 2);

            $table->timestamps();

            $table->index(['shop_id', 'purchase_return_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
    }
};
