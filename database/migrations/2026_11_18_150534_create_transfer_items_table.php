
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transfer_id')
                ->constrained('transfers')
                ->restrictOnDelete();

            $table->foreignId('product_id')
                ->constrained('products')
                ->restrictOnDelete();

            $table->decimal('requested_quantity', 12, 4);
            $table->decimal('dispatched_quantity', 12, 4)->default(0);
            $table->decimal('received_quantity', 12, 4)->default(0);
            $table->decimal('accepted_quantity', 12, 4)->default(0);

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->unique(
                ['transfer_id', 'product_id'],
                'transfer_items_transfer_product_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_items');
    }
};
