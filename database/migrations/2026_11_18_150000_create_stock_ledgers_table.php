
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_ledgers', function (Blueprint $table) {
            $table->id();
<<<<<<< HEAD:database/migrations/2026_11_18_150000_create_stock_ledgers_table.php
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); 
            $table->decimal('quantity', 12, 4);
            $table->string('reference_document')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('notes')->nullable();
=======

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('warehouse_id')
                ->constrained()
                ->restrictOnDelete();

            $table->enum('transaction_type', [
                'INBOUND',
                'OUTBOUND',
                'ADJUSTMENT',
                'TRANSFER',
            ]);

            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_cost', 12, 4)->default(0);

            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('recorded_at');

>>>>>>> origin/main:database/migrations/2026_10_31_214953_create_stock_ledgers_table.php
            $table->timestamps();

            $table->index(
                ['product_id', 'warehouse_id', 'recorded_at'],
                'stock_ledger_product_warehouse_date_idx'
            );

            $table->index(
                ['reference_type', 'reference_id'],
                'stock_ledger_reference_idx'
            );

            $table->index('transaction_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_ledgers');
    }
};
