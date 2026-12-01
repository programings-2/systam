<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->uuid('appointment_id')->nullable();
            $table->foreignUuid('doctor_user_id')->constrained('users');
            $table->foreignUuid('assistant_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained('rooms')->nullOnDelete();
            $table->string('visit_number', 32);
            $table->text('chief_complaint')->nullable();
            $table->text('clinical_notes')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('signed_at')->nullable();
            $table->foreignUuid('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'visit_number']);
            $table->index(['tenant_id', 'patient_id']);
        });

        Schema::create('visit_amendments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->constrained()->cascadeOnDelete();
            $table->jsonb('original_content');
            $table->jsonb('amended_content');
            $table->text('reason');
            $table->foreignUuid('amended_by')->constrained('users');
            $table->timestampTz('amended_at');
            $table->timestampsTz();
        });

        Schema::create('diagnoses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('visit_diagnoses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('diagnosis_id')->constrained();
            $table->string('tooth_code', 4)->nullable();
            $table->string('surface_code', 8)->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('tooth_definitions', function (Blueprint $table) {
            $table->string('code', 4)->primary();
            $table->string('dentition', 12);
            $table->string('arch', 8);
            $table->smallInteger('position');
            $table->string('display_name');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('odontogram_conditions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->string('category', 32);
            $table->string('display_color', 16);
            $table->string('display_symbol', 8);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('odontogram_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tooth_code', 4);
            $table->string('surface_code', 8)->nullable();
            $table->foreignUuid('condition_id')->nullable()->constrained('odontogram_conditions')->nullOnDelete();
            $table->string('event_type', 12)->default('set');
            $table->text('notes')->nullable();
            $table->timestampTz('effective_at');
            $table->foreignUuid('recorded_by')->constrained('users');
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id', 'tooth_code']);
            $table->index(['tenant_id', 'patient_id', 'created_at']);
        });

        Schema::create('odontogram_snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('snapshot');
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['odontogram_snapshots', 'odontogram_events', 'odontogram_conditions', 'tooth_definitions', 'visit_diagnoses', 'diagnoses', 'visit_amendments', 'visits'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
