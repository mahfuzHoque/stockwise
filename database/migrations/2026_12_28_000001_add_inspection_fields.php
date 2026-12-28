<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original inspections table has only an ID and timestamps.
        Schema::table('inspections', function (Blueprint $table) {
            $table->foreignId('receiving_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();

            // How the delivered units of this line were split.
            $table->unsignedInteger('accepted_quantity')->default(0);
            $table->unsignedInteger('rejected_quantity')->default(0);
            $table->unsignedInteger('quarantined_quantity')->default(0);
            $table->text('reason')->nullable();

            // Filled in once, when someone decides on the quarantined units.
            $table->unsignedInteger('released_quantity')->nullable();
            $table->foreignId('released_receiving_id')->nullable()->constrained('receivings')->restrictOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();

            $table->unique(['receiving_id', 'purchase_order_item_id'], 'inspection_line_unique');
        });
    }

    public function down(): void
    {
        // Only this feature writes to the table, so rebuild the original stub.
        Schema::drop('inspections');
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
        });
    }
};
