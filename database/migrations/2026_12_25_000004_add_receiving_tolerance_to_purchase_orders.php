<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            // Orders created under the original, strict receiving rule stay at 0%.
            $table->unsignedTinyInteger('tolerance_percent')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')->where('tolerance_percent', '>', 0)->exists()) {
            throw new RuntimeException('Preserve the receiving terms of existing orders before rollback.');
        }

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropColumn('tolerance_percent');
        });
    }
};
