<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('chair_code', 32)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->unique(['branch_id', 'name']);
        });

        Schema::create('staff_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('employee_code', 32)->nullable();
            $table->string('job_title')->nullable();
            $table->string('specialty')->nullable();
            $table->string('license_number')->nullable();
            $table->string('employment_status', 20)->default('active');
            $table->date('hire_date')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id']);
        });

        Schema::create('staff_branch_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('staff_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained()->cascadeOnDelete();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->timestampsTz();
            $table->unique(['staff_profile_id', 'branch_id']);
        });

        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('doctor_user_id')->constrained('users')->cascadeOnDelete();
            $table->smallInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'doctor_user_id', 'branch_id']);
        });
        DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT doctor_schedules_weekday_check CHECK (weekday BETWEEN 0 AND 6)');
        DB::statement('ALTER TABLE doctor_schedules ADD CONSTRAINT doctor_schedules_time_check CHECK (start_time < end_time)');

        Schema::create('services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->string('category')->nullable();
            $table->smallInteger('default_duration_minutes')->default(30);
            $table->decimal('default_price', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        foreach (['services', 'doctor_schedules', 'staff_branch_assignments', 'staff_profiles', 'rooms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
