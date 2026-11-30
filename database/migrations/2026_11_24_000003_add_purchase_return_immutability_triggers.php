<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_returns_restrict_update');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_purchase_returns_restrict_update
            BEFORE UPDATE ON purchase_returns
            FOR EACH ROW
            BEGIN
                IF OLD.status IN ('completed', 'cancelled') THEN
                    IF NOT (NEW.total <=> OLD.total)
                       OR (NEW.purchase_id <> OLD.purchase_id)
                       OR (NEW.shop_id <> OLD.shop_id)
                       OR (NEW.status <> OLD.status) THEN
                        SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Completed purchase return totals, purchase, and shop are frozen.';
                    END IF;
                END IF;
            END
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_returns_prevent_delete');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_purchase_returns_prevent_delete
            BEFORE DELETE ON purchase_returns
            FOR EACH ROW
            BEGIN
                IF OLD.status IN ('completed', 'cancelled') THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Completed purchase returns cannot be deleted.';
                END IF;
            END
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_return_items_prevent_update');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_purchase_return_items_prevent_update
            BEFORE UPDATE ON purchase_return_items
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Purchase return items are append-only and cannot be updated.';
            END
        SQL);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_return_items_prevent_delete');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_purchase_return_items_prevent_delete
            BEFORE DELETE ON purchase_return_items
            FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Purchase return items are append-only and cannot be deleted.';
            END
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_returns_restrict_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_returns_prevent_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_return_items_prevent_update');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_purchase_return_items_prevent_delete');
    }
};
