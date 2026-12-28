<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1) Each product uses one method: oldest first, or earliest expiry first.
        Schema::table('products', function (Blueprint $table) {
            $table->enum('allocation_method', ['fifo', 'fefo'])->default('fifo');
        });

        // 2) How much of each batch is still left.
        Schema::table('batches', function (Blueprint $table) {
            $table->decimal('quantity_remaining', 12, 4)->default(0);
        });

        // Batches recorded before today start out full.
        DB::table('batches')->update(['quantity_remaining' => DB::raw('quantity_received')]);

        // 3) Which batches each stock issue was taken from.
        Schema::create('batch_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_ledger_id')->constrained()->restrictOnDelete();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->timestamps();

            $table->unique(['stock_ledger_id', 'batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_allocations');

        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn('quantity_remaining');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('allocation_method');
        });
    }
};