<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_takes', function (Blueprint $table): void {
            $table->decimal('total_gain_value', 14, 2)->default('0.00');
            $table->decimal('total_loss_value', 14, 2)->default('0.00');
            $table->unsignedInteger('counted_items_count')->default(0);
            $table->unsignedInteger('adjusted_items_count')->default(0);
        });

        Schema::table('stock_take_items', function (Blueprint $table): void {
            $table->timestamp('adjusted_at')->nullable();
            $table->unsignedBigInteger('adjustment_movement_id')->nullable();
            $table->index(['shop_id', 'adjustment_movement_id']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_take_items', function (Blueprint $table): void {
            $table->dropIndex(['shop_id', 'adjustment_movement_id']);
            $table->dropColumn(['adjusted_at', 'adjustment_movement_id']);
        });

        Schema::table('stock_takes', function (Blueprint $table): void {
            $table->dropColumn([
                'total_gain_value',
                'total_loss_value',
                'counted_items_count',
                'adjusted_items_count',
            ]);
        });
    }
};
