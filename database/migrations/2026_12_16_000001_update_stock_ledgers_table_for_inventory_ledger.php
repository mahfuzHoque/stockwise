<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 3 - Real-Time Inventory Ledger.
 *
 * IMPORTANT - read this before touching this file.
 * -------------------------------------------------
 * A `stock_ledgers` table ALREADY EXISTS (migration
 * 2026_10_31_214953_create_stock_ledgers_table.php) and is already written to
 * by TransferController and WarehouseController. Feature 3 asked for a
 * `stock_ledgers` table with a different shape (type/quantity/location_id/
 * notes, integer quantity, no updated_at tracking). Creating a second,
 * differently-named table would fork stock history into two places, so this
 * migration ALTERS the existing table in place instead:
 *
 *   - transaction_type (INBOUND/OUTBOUND/ADJUSTMENT/TRANSFER) is renamed to
 *     `type` and re-enumerated to the Feature 3 vocabulary
 *     (receipt/issue/transfer_out/transfer_in/adjustment/transfer).
 *     `transfer` is kept only so TRANSFER rows (if any exist) remain valid;
 *     new code never writes it.
 *   - Historic rows are remapped: INBOUND -> transfer_in, OUTBOUND ->
 *     transfer_out, ADJUSTMENT -> adjustment, TRANSFER -> transfer.
 *   - A real bug is fixed as part of this remap: TransferController's
 *     dispatch() step recorded OUTBOUND rows with a POSITIVE quantity, so a
 *     naive SUM(quantity) would have counted outgoing stock as incoming. This
 *     migration flips the sign on existing OUTBOUND rows so SUM(quantity)
 *     is correct for historic data too.
 *   - quantity changes from decimal(12,4) to a signed integer (Feature 3
 *     requires whole, non-zero, signed quantities). Fractional historic
 *     values are rounded; see the note printed to the console if any exist.
 *   - location_id (nullable) and notes (nullable) are added. There is no
 *     locations table anywhere in this codebase yet, so location_id is a
 *     plain nullable column with no foreign key - safe to wire up later.
 *   - created_at is kept as the single immutable timestamp (see the
 *     StockLedger model: `const UPDATED_AT = null;` stops Eloquent from ever
 *     touching updated_at, which satisfies "append-only" without a
 *     destructive column drop).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Rename the column while the OLD enum values are still valid,
        //    and add the new nullable columns.
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->renameColumn('transaction_type', 'type');
            $table->unsignedBigInteger('location_id')->nullable()->after('warehouse_id');
            $table->text('notes')->nullable()->after('reference_id');
        });

        // 2) Widen the enum to accept BOTH the old and new values at once.
        //    This has to happen BEFORE the data remap in step 4: MySQL
        //    rejects an UPDATE that writes a value the current enum
        //    definition doesn't allow yet, even in the same migration.
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->enum('type', [
                'INBOUND', 'OUTBOUND', 'ADJUSTMENT', 'TRANSFER', // old values, still valid during the remap below
                'receipt', 'issue', 'transfer_out', 'transfer_in', 'adjustment', 'transfer', // new values
            ])->change();
        });

        // 3) Fix the sign-bug: existing OUTBOUND rows were stored positive.
        DB::table('stock_ledgers')
            ->where('type', 'OUTBOUND')
            ->where('quantity', '>', 0)
            ->update(['quantity' => DB::raw('quantity * -1')]);

        // 4) Remap legacy values to the Feature 3 vocabulary.
        DB::table('stock_ledgers')->where('type', 'INBOUND')->update(['type' => 'transfer_in']);
        DB::table('stock_ledgers')->where('type', 'OUTBOUND')->update(['type' => 'transfer_out']);
        DB::table('stock_ledgers')->where('type', 'ADJUSTMENT')->update(['type' => 'adjustment']);
        DB::table('stock_ledgers')->where('type', 'TRANSFER')->update(['type' => 'transfer']);

        // 5) Round any fractional quantities before the column becomes an
        //    integer, and warn if that actually changes a value.
        $fractional = DB::table('stock_ledgers')
            ->whereRaw('quantity != ROUND(quantity)')
            ->count();

        if ($fractional > 0) {
            DB::table('stock_ledgers')->update(['quantity' => DB::raw('ROUND(quantity)')]);
            fwrite(STDOUT, "  > NOTE: {$fractional} existing stock_ledgers row(s) had a fractional quantity and were rounded to the nearest whole number to satisfy Feature 3's integer-quantity rule.\n");
        }

        // 6) Now that every row has been remapped, narrow the enum down to
        //    its final list and re-type quantity as an integer. Laravel 11+
        //    no longer needs doctrine/dbal for change() on MySQL.
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->enum('type', [
                'receipt',
                'issue',
                'transfer_out',
                'transfer_in',
                'adjustment',
                'transfer', // legacy value kept so old rows stay valid; new code never writes it
            ])->change();

            $table->integer('quantity')->change();
        });

        // 7) Indexes that the Feature 3 filter/list screens need.
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->index(['product_id', 'warehouse_id'], 'stock_ledger_product_warehouse_idx');
            $table->index('user_id', 'stock_ledger_user_idx');
            $table->index('location_id', 'stock_ledger_location_idx');
        });
    }

    public function down(): void
    {
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->dropIndex('stock_ledger_product_warehouse_idx');
            $table->dropIndex('stock_ledger_user_idx');
            $table->dropIndex('stock_ledger_location_idx');
        });

        // Widen the enum again before remapping values back down, for the
        // same reason step 2 of up() does: MySQL rejects writing a value
        // the current enum definition doesn't allow yet.
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->enum('type', [
                'INBOUND', 'OUTBOUND', 'ADJUSTMENT', 'TRANSFER',
                'receipt', 'issue', 'transfer_out', 'transfer_in', 'adjustment', 'transfer',
            ])->change();
        });

        DB::table('stock_ledgers')->where('type', 'transfer_in')->update(['type' => 'INBOUND']);
        DB::table('stock_ledgers')->where('type', 'transfer_out')->update(['type' => 'OUTBOUND']);
        DB::table('stock_ledgers')->where('type', 'adjustment')->update(['type' => 'ADJUSTMENT']);
        DB::table('stock_ledgers')->where('type', 'transfer')->update(['type' => 'TRANSFER']);
        DB::table('stock_ledgers')->where('type', 'issue')->update(['type' => 'OUTBOUND']);
        DB::table('stock_ledgers')->where('type', 'receipt')->update(['type' => 'INBOUND']);

        DB::table('stock_ledgers')
            ->where('type', 'OUTBOUND')
            ->where('quantity', '<', 0)
            ->update(['quantity' => DB::raw('quantity * -1')]);

        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->decimal('quantity', 12, 4)->change();

            $table->enum('type', [
                'INBOUND',
                'OUTBOUND',
                'ADJUSTMENT',
                'TRANSFER',
            ])->change();
        });

        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->dropColumn(['location_id', 'notes']);
            $table->renameColumn('type', 'transaction_type');
        });
    }
};
