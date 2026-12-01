<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('phone', 32)->nullable()->index();
            $table->string('password');
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('phone_verified_at')->nullable();
            $table->string('status', 20)->default('active');
            $table->string('locale', 8)->default('ar');
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('country_code', 2)->default('YE');
            $table->string('timezone', 64)->default('Asia/Aden');
            $table->string('default_locale', 8)->default('ar');
            $table->string('currency', 3)->default('YER');
            $table->string('status', 20)->default('active');
            $table->uuid('logo_file_id')->nullable();
            $table->timestampsTz();
            $table->timestampTz('archived_at')->nullable();
            $table->index('status');
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 32);
            $table->string('phone', 32)->nullable();
            $table->string('address')->nullable();
            $table->string('timezone', 64)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("CREATE UNIQUE INDEX branches_one_primary_active ON branches (tenant_id) WHERE is_primary AND status = 'active'");

        Schema::create('memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active');
            $table->boolean('is_owner')->default(false);
            $table->timestampTz('joined_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('membership_branches', function (Blueprint $table) {
            $table->foreignUuid('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained()->cascadeOnDelete();
            $table->primary(['membership_id', 'branch_id']);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug', 64);
            $table->boolean('is_system')->default(false);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'slug']);
        });
        DB::statement('CREATE UNIQUE INDEX roles_platform_slug_unique ON roles (slug) WHERE tenant_id IS NULL');

        Schema::create('permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key', 96)->unique();
            $table->string('description')->nullable();
            $table->string('group', 48)->nullable()->index();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('membership_roles', function (Blueprint $table) {
            $table->foreignUuid('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['membership_id', 'role_id']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->foreignUuid('role_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('branch_ids')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_hash', 64)->index();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('tenant_settings', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('settings')->default('{}');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::create('branch_settings', function (Blueprint $table) {
            $table->foreignUuid('branch_id')->primary()->constrained()->cascadeOnDelete();
            $table->jsonb('working_hours')->default('{}');
            $table->jsonb('holiday_settings')->default('{}');
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::create('platform_staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('status', 20)->default('active');
            $table->boolean('mfa_enabled')->default(false);
            $table->timestampsTz();
        });

        Schema::create('support_access_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('requested_by')->constrained('users');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('support_user_id')->constrained('users');
            $table->jsonb('scope')->default('{}');
            $table->text('reason');
            $table->timestampTz('starts_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'support_user_id']);
        });
    }

    public function down(): void
    {
        foreach (['support_access_grants', 'platform_staff', 'branch_settings', 'tenant_settings', 'user_sessions',
                  'invitations', 'membership_roles', 'role_permissions', 'permissions', 'roles',
                  'membership_branches', 'memberships', 'branches', 'tenants', 'users'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
