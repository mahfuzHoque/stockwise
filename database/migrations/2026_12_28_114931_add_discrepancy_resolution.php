<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The old table was an unused placeholder with only an id and dates.
        Schema::dropIfExists('adjustments');

        // 1) One row per request to correct stock after a count.
        Schema::create('adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();

            // Filled in when someone approves or rejects it.
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
        });

        // 2) One row per difference, with the reason found.
        Schema::create('adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adjustment_id')->constrained()->restrictOnDelete();
            $table->foreignId('stocktake_line_id')->constrained()->restrictOnDelete();

            // The change to make. Negative means stock is missing.
            $table->decimal('quantity', 12, 4);
            $table->string('reason', 500);

            // The ledger entry made on approval. Empty until then.
            $table->foreignId('stock_ledger_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['adjustment_id', 'stocktake_line_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adjustment_lines');
        Schema::dropIfExists('adjustments');

        // Put the placeholder back.
        Schema::create('adjustments', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }
};