
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();

            // Product identification
            $table->string('sku', 100)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();

            // Product classification
            $table->string('category', 100)->index();
            $table->string('unit_of_measure', 50);

            // Inventory configuration
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->unsignedInteger('minimum_stock_level')->default(0);

            // Product lifecycle
            $table->enum('status', [
                'active',
                'inactive',
                'discontinued',
            ])->default('active')->index();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
