<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('primary_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('medical_record_no', 32);
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->date('date_of_birth')->nullable();
            $table->string('sex', 12)->default('unknown');
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->jsonb('emergency_contact')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->timestampTz('archived_at')->nullable();
            $table->unique(['tenant_id', 'medical_record_no']);
            $table->index(['tenant_id', 'phone']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("CREATE INDEX patients_search_idx ON patients USING gin (to_tsvector('simple', coalesce(first_name,'') || ' ' || coalesce(middle_name,'') || ' ' || coalesce(last_name,'')))");

        Schema::create('patient_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship')->nullable();
            $table->string('phone', 32)->nullable();
            $table->boolean('is_emergency')->default(false);
            $table->timestampsTz();
        });

        Schema::create('patient_medical_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->string('condition_name');
            $table->text('details')->nullable();
            $table->string('status', 20)->default('active');
            $table->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
        });

        Schema::create('patient_allergies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->string('substance');
            $table->string('reaction')->nullable();
            $table->string('severity', 16)->default('unknown');
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });

        Schema::create('patient_medications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->string('medication_name');
            $table->string('dose')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->string('consent_type', 64);
            $table->string('version', 16);
            $table->string('status', 20)->default('signed');
            $table->string('signed_by_name');
            $table->timestampTz('signed_at');
            $table->uuid('evidence_file_id')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['consents', 'patient_medications', 'patient_allergies', 'patient_medical_histories', 'patient_contacts', 'patients'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
