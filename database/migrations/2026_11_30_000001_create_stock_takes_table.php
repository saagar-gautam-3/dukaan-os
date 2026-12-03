<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_takes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();

            $table->string('take_no');
            $table->string('status', 20)->default('draft');
            $table->text('note')->nullable();

            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->unique(['shop_id', 'take_no']);
            $table->index(['shop_id', 'status']);
            $table->tenantCompositeIndex();
        });

        Schema::create('stock_take_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops')->cascadeOnDelete();

            $table->foreignId('stock_take_id');
            $table->foreign(['shop_id', 'stock_take_id'])
                ->references(['shop_id', 'id'])
                ->on('stock_takes')
                ->cascadeOnDelete();

            $table->foreignId('product_id');
            $table->foreign(['shop_id', 'product_id'])
                ->references(['shop_id', 'id'])
                ->on('products')
                ->restrictOnDelete();

            $table->decimal('system_qty', 14, 3)->default('0.000');
            $table->decimal('counted_qty', 14, 3)->nullable();
            $table->decimal('difference', 14, 3)->nullable();
            $table->decimal('unit_cost', 14, 2)->default('0.00');

            $table->timestamps();

            $table->unique(['stock_take_id', 'product_id']);
            $table->index(['shop_id', 'stock_take_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_take_items');
        Schema::dropIfExists('stock_takes');
    }
};
