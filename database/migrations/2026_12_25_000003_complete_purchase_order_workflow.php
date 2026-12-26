<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original receivings table has only IDs and timestamps.
        if (DB::table('receivings')->exists()) {
            throw new RuntimeException('Map existing receipts to orders before adding these fields.');
        }

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->text('cancellation_reason')->nullable();
        });

        Schema::table('receivings', function (Blueprint $table) {
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('delivery_reference', 80);
            $table->unique(['purchase_order_id', 'delivery_reference'], 'po_delivery_unique');
        });

        Schema::create('receiving_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receiving_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->foreignId('stock_ledger_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['receiving_id', 'purchase_order_item_id'], 'receipt_line_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')->whereNotNull('finalized_at')->exists()
            || DB::table('receivings')->exists() || DB::table('receiving_items')->exists()) {
            throw new RuntimeException('Preserve receipt and finalization history before rolling back.');
        }

        Schema::drop('receiving_items');
        Schema::table('receivings', function (Blueprint $table) {
            $table->dropForeign(['purchase_order_id']);
            $table->dropForeign(['received_by']);
            $table->dropUnique('po_delivery_unique');
            $table->dropColumn(['purchase_order_id', 'received_by', 'delivery_reference']);
        });
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finalized_by');
            $table->dropColumn(['finalized_at', 'cancellation_reason']);
        });
    }
};
