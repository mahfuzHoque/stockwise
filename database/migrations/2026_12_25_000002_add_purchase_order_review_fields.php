<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing drafts remain drafts. Populate these fields at submission and review.
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->string('budget_scope_type', 20)->nullable();
            $table->string('budget_scope_value')->nullable();
            $table->foreignId('budget_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('requires_approval_role', 30)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')->whereNotNull('submitted_at')->orWhereNotNull('reviewed_at')->exists()) {
            throw new RuntimeException('Review history exists. Preserve it before rolling back.');
        }

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('budget_id');
            $table->dropColumn([
                'submitted_at', 'budget_scope_type', 'budget_scope_value',
                'requires_approval_role', 'reviewed_at', 'rejection_reason',
            ]);
        });
    }
};
