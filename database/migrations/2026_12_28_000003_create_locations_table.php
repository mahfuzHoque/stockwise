<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('zone', 50);
            $table->string('rack', 50);
            $table->string('bin', 50);
            $table->timestamps();
            $table->unique(['warehouse_id', 'zone', 'rack', 'bin']);
        });

        // stock_ledgers.location_id already exists, but pointed at no table.
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->foreign('location_id')->references('id')->on('locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_ledgers', function (Blueprint $table) {
            $table->dropForeign(['location_id']);
        });
        Schema::dropIfExists('locations');
    }
};
