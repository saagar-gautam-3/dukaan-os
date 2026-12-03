<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_takes_restrict_update');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_stock_takes_restrict_update
            BEFORE UPDATE ON stock_takes
            FOR EACH ROW
            BEGIN
                IF OLD.status IN ('completed', 'cancelled') THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Completed or cancelled stock takes are immutable and cannot be modified.';
                END IF;
            END
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_takes_prevent_delete');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_stock_takes_prevent_delete
            BEFORE DELETE ON stock_takes
            FOR EACH ROW
            BEGIN
                IF OLD.status IN ('completed', 'cancelled') THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Completed or cancelled stock takes cannot be deleted.';
                END IF;
            END
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_take_items_restrict_update');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_stock_take_items_restrict_update
            BEFORE UPDATE ON stock_take_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM stock_takes WHERE id = OLD.stock_take_id) IN ('completed', 'cancelled') THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Stock take items of a completed or cancelled take are immutable.';
                END IF;
            END
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_take_items_prevent_delete');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_stock_take_items_prevent_delete
            BEFORE DELETE ON stock_take_items
            FOR EACH ROW
            BEGIN
                IF (SELECT status FROM stock_takes WHERE id = OLD.stock_take_id) IN ('completed', 'cancelled') THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Stock take items of a completed or cancelled take cannot be deleted.';
                END IF;
            END
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_takes_restrict_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_takes_prevent_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_take_items_restrict_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_stock_take_items_prevent_delete');
    }
};
