<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('warehouse_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('lot_number', 100);
            $table->date('received_date');
            $table->date('expiry_date')->nullable();   // null = product does not expire

            $table->decimal('quantity_received', 12, 4);

            $table->enum('status', [
                'active',
                'near_expiry',
                'expired',
                'quarantined',
            ])->default('active')->index();

            $table->text('notes')->nullable();

            $table->timestamps();

            // The same lot cannot be entered twice for a product in a warehouse.
            $table->unique(
                ['product_id', 'warehouse_id', 'lot_number'],
                'batches_product_warehouse_lot_unique'
            );

            $table->index('expiry_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};