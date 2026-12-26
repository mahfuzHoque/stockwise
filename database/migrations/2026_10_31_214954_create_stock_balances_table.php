
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('warehouse_id')
                ->constrained()
                ->restrictOnDelete();

            $table->decimal('on_hand', 12, 4)->default(0);
            $table->decimal('reserved', 12, 4)->default(0);
            $table->decimal('allocated', 12, 4)->default(0);

            $table->timestamps();

            $table->unique(
                ['product_id', 'warehouse_id'],
                'stock_balances_product_warehouse_unique'
            );

            $table->index('warehouse_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
    }
};
