<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reorder_rules', function (Blueprint $table) {
            // Null means the rule only raises alerts and is not planned yet.
            $table->unsignedInteger('max_level')->nullable()->after('min_level');
        });
    }

    public function down(): void
    {
        Schema::table('reorder_rules', function (Blueprint $table) {
            $table->dropColumn('max_level');
        });
    }
};
