<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('patient_id')->constrained();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('invoice_number', 32);
            $table->string('currency', 3);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->decimal('balance_due', 12, 2)->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestampTz('issued_at')->nullable();
            $table->timestampTz('due_at')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'invoice_number']);
            $table->index(['tenant_id', 'patient_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->foreignUuid('treatment_plan_item_id')->nullable()->constrained('treatment_plan_items')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('opened_by')->constrained('users');
            $table->decimal('opening_amount', 12, 2)->default(0);
            $table->decimal('expected_amount', 12, 2)->nullable();
            $table->decimal('counted_amount', 12, 2)->nullable();
            $table->decimal('difference_amount', 12, 2)->nullable();
            $table->string('status', 20)->default('open');
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_notes')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'branch_id', 'status']);
        });
        DB::statement("CREATE UNIQUE INDEX cash_sessions_one_open_per_branch ON cash_sessions (branch_id) WHERE status = 'open'");

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('patient_id')->constrained();
            $table->foreignUuid('invoice_id')->constrained();
            $table->string('payment_number', 32);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->string('method', 32);
            $table->string('reference')->nullable();
            $table->string('status', 20)->default('completed');
            $table->foreignUuid('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('received_at');
            $table->string('idempotency_key', 64)->nullable();
            $table->foreignUuid('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'payment_number']);
            $table->index(['tenant_id', 'patient_id']);
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
        DB::statement('CREATE UNIQUE INDEX payments_idempotency_unique ON payments (tenant_id, idempotency_key) WHERE idempotency_key IS NOT NULL');

        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('payment_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->text('reason');
            $table->string('status', 20)->default('completed');
            $table->foreignUuid('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('refunded_at');
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount > 0)');

        Schema::create('receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('payment_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_number', 32);
            $table->timestampTz('issued_at');
            $table->uuid('file_object_id')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'receipt_number']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cash_session_id')->constrained()->cascadeOnDelete();
            $table->string('movement_type', 24);
            $table->decimal('amount', 12, 2);
            $table->string('source_type', 32)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('description')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();
        });
        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_check CHECK (amount > 0)');

        Schema::create('doctor_commission_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('doctor_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('calculation_basis', 24)->default('percent_of_paid');
            $table->decimal('rate', 8, 4);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestampsTz();
        });

        Schema::create('commission_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('doctor_user_id')->constrained('users');
            $table->foreignUuid('invoice_item_id')->constrained()->cascadeOnDelete();
            $table->decimal('basis_amount', 12, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->string('status', 20)->default('accrued');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['commission_entries', 'doctor_commission_rules', 'cash_movements', 'cash_sessions', 'receipts',
                  'refunds', 'payments', 'invoice_items', 'invoices'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
