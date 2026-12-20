<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Feature 5 - Low-Stock Alerting: minimum stock thresholds per
 * product + warehouse pair.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_rules', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('warehouse_id')
                ->constrained()
                ->restrictOnDelete();

            $table->unsignedInteger('min_level');

            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id'], 'reorder_rules_product_warehouse_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reorder_rules');
    }
};
