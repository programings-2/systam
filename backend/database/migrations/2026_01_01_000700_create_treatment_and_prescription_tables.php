<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treatment_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_number', 32);
            $table->string('title')->nullable();
            $table->string('status', 24)->default('draft');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('tax_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'plan_number']);
            $table->index(['tenant_id', 'patient_id']);
        });

        Schema::create('treatment_plan_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('treatment_plans')->cascadeOnDelete();
            $table->foreignUuid('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tooth_code', 4)->nullable();
            $table->string('surface_code', 8)->nullable();
            $table->string('description');
            $table->decimal('quantity', 12, 2)->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->string('status', 24)->default('proposed');
            $table->foreignUuid('assigned_doctor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('performed_visit_id')->nullable()->constrained('visits')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('treatment_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('treatment_plans')->cascadeOnDelete();
            $table->string('decision', 24);
            $table->string('approved_by_name');
            $table->timestampTz('approved_at');
            $table->string('method', 24)->default('in_person');
            $table->text('notes')->nullable();
            $table->timestampsTz();
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('prescription_number', 32);
            $table->foreignUuid('doctor_user_id')->constrained('users');
            $table->string('status', 20)->default('issued');
            $table->timestampTz('issued_at');
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'prescription_number']);
            $table->index(['tenant_id', 'patient_id']);
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('prescription_id')->constrained()->cascadeOnDelete();
            $table->string('medication_name');
            $table->string('active_ingredient')->nullable();
            $table->string('strength')->nullable();
            $table->string('dosage_form')->nullable();
            $table->string('dose');
            $table->string('route')->nullable();
            $table->string('frequency');
            $table->string('duration')->nullable();
            $table->string('quantity')->nullable();
            $table->text('instructions')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['prescription_items', 'prescriptions', 'treatment_approvals', 'treatment_plan_items', 'treatment_plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
