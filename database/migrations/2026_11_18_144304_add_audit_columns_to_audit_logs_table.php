<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // Who. No foreign key on purpose: audit rows must survive user changes.
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name')->nullable();

            // What
            $table->string('module', 50)->index();      // e.g. inventory, procurement, config
            $table->string('action', 50)->index();      // e.g. created, updated, approved, posted
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('document_ref', 100)->nullable()->index(); // e.g. PO-0012
            $table->text('description')->nullable();

            // Before / after
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->string('ip_address', 45)->nullable();

            $table->index(['auditable_type', 'auditable_id']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['auditable_type', 'auditable_id']);
            $table->dropColumn([
                'user_id', 'user_name', 'module', 'action',
                'auditable_type', 'auditable_id', 'document_ref',
                'description', 'old_values', 'new_values', 'ip_address',
            ]);
        });
    }
};