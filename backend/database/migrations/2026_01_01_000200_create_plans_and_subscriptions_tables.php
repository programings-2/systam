<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('billing_interval', 16)->default('monthly');
            $table->decimal('price', 12, 2)->default(0);
            $table->string('currency', 3)->default('YER');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key', 64);
            $table->jsonb('feature_value')->default('{}');
            $table->timestampsTz();
            $table->unique(['plan_id', 'feature_key']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained();
            $table->string('status', 24)->default('trialing');
            $table->timestampTz('trial_ends_at')->nullable();
            $table->timestampTz('current_period_start');
            $table->timestampTz('current_period_end');
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('suspended_at')->nullable();
            $table->timestampTz('grace_ends_at')->nullable();
            $table->uuid('pending_plan_id')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_number', 32)->unique();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('status', 20)->default('issued');
            $table->timestampTz('issued_at');
            $table->timestampTz('due_at');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('platform_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('platform_invoice_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 32);
            $table->string('reference')->nullable();
            $table->string('status', 20)->default('recorded');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
        });

        Schema::create('tenant_usage_counters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('feature_key', 64);
            $table->string('period_key', 16);
            $table->bigInteger('usage_count')->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'feature_key', 'period_key']);
        });
    }

    public function down(): void
    {
        foreach (['tenant_usage_counters', 'platform_payments', 'platform_invoices', 'subscriptions', 'plan_features', 'plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
