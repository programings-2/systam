<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('mfa_secret')->nullable();
            $table->timestampTz('mfa_enabled_at')->nullable();
            $table->json('mfa_recovery_codes')->nullable();
            $table->timestampTz('mfa_last_used_at')->nullable();
        });

        Schema::create('platform_feature_flags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 80)->unique();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->boolean('enabled')->default(false);
            $table->json('metadata')->nullable();
            $table->timestampsTz();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 200);
            $table->text('body');
            $table->string('severity', 20)->default('info');
            $table->string('audience', 20)->default('all');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('lab_case_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('lab_case_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('file_object_id')->constrained()->cascadeOnDelete();
            $table->string('category', 64)->default('attachment');
            $table->string('description', 255)->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('commission_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('doctor_user_id')->constrained('users');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('paid');
            $table->text('notes')->nullable();
            $table->foreignUuid('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'doctor_user_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_payouts');
        Schema::dropIfExists('lab_case_files');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('platform_feature_flags');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['mfa_secret', 'mfa_enabled_at', 'mfa_recovery_codes', 'mfa_last_used_at']);
        });
    }
};
