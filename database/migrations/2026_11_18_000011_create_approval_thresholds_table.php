<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_thresholds', function (Blueprint $table) {
            $table->id();
            $table->decimal('min_amount', 14, 2)->unique(); // PO totals at or above this need required_role
            $table->string('required_role', 30);            // approver | senior_manager
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_thresholds');
    }
};
