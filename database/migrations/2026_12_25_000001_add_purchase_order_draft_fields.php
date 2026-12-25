<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original tables contain only IDs and timestamps. Never guess who
        // created a legacy order or which supplier, warehouse or items it used.
        $this->requireEmptyTables();

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('total_amount', 14, 2);
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('ordered_quantity');
            $table->decimal('unit_price', 12, 4);
            $table->unique(['purchase_order_id', 'product_id'], 'po_item_product_unique');
        });
    }

    public function down(): void
    {
        $this->requireEmptyTables();

        Schema::table('purchase_order_items', function (Blueprint $table) {
            // MariaDB may use the composite unique index for the order foreign key.
            $table->dropForeign(['purchase_order_id']);
            $table->dropForeign(['product_id']);
            $table->dropUnique('po_item_product_unique');
            $table->dropColumn(['purchase_order_id', 'product_id', 'ordered_quantity', 'unit_price']);
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['status', 'expected_delivery_date', 'total_amount']);
        });
    }

    private function requireEmptyTables(): void
    {
        if (DB::table('purchase_orders')->exists() || DB::table('purchase_order_items')->exists()) {
            throw new RuntimeException('Purchase order records exist. Review them before changing the schema.');
        }
    }
};
