<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The old table was an unused placeholder with only an id and dates.
        Schema::dropIfExists('stocktakes');

        // 1) One row per count session.
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();

            // Empty means the whole warehouse is counted.
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();

            $table->string('status', 20)->default('open')->index();
            $table->text('notes')->nullable();
            $table->foreignId('started_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        // 2) One row per item on the count sheet.
        Schema::create('stocktake_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();

            // Empty means stock that is not in any batch.
            $table->foreignId('batch_id')->nullable()->constrained()->restrictOnDelete();

            // Frozen when the session starts. It never changes afterwards.
            $table->decimal('system_quantity', 12, 4);

            // Empty means not counted yet.
            $table->decimal('counted_quantity', 12, 4)->nullable();
            $table->timestamps();

            $table->unique(['stocktake_id', 'product_id', 'batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_lines');
        Schema::dropIfExists('stocktakes');

        // Put the placeholder back.
        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }
};