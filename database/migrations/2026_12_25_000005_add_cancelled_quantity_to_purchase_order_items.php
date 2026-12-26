<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            // Only partial deliveries closed by cancelling the remainder use this field.
            $table->unsignedInteger('cancelled_quantity')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_order_items')->where('cancelled_quantity', '>', 0)->exists()) {
            throw new RuntimeException('Preserve cancelled quantities before rolling back.');
        }

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('cancelled_quantity');
        });
    }
};
