<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The shared Product spec is (name, sku, status) but the stub migration has no status.
        // Guarded so it is a no-op once the Product owner adds the column themselves.
        if (Schema::hasColumn('products', 'status')) {
            return;
        }

        Schema::table('products', function (Blueprint $table) {
            $table->string('status', 20)->default('active')->index()->after('name');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'status')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('status');
            });
        }
    }
};
