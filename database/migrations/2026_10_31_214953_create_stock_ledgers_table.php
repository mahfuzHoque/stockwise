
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
