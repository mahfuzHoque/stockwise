<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('scope_type', 20);   // department | category
            $table->string('scope_value');      // e.g. "Operations" or "Electronics"
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('limit_amount', 14, 2);
            $table->decimal('spent_amount', 14, 2)->default(0);
            $table->string('status', 20)->default('active'); // active | inactive
            $table->timestamps();

            // Budget::check() looks budgets up by scope + status + period.
            $table->index(['scope_value', 'scope_type', 'status', 'period_start', 'period_end'], 'budgets_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
