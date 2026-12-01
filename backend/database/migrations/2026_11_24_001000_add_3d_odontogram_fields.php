<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odontogram_conditions', function (Blueprint $table) {
            $table->string('name_en')->nullable();
        });

        Schema::table('tooth_definitions', function (Blueprint $table) {
            $table->string('display_name_en')->nullable();
        });

        Schema::table('odontogram_events', function (Blueprint $table) {
            $table->foreignUuid('visit_diagnosis_id')->nullable()->constrained('visit_diagnoses')->nullOnDelete();
            $table->foreignUuid('treatment_plan_item_id')->nullable()->constrained('treatment_plan_items')->nullOnDelete();
            $table->index(['tenant_id', 'patient_id', 'visit_id'], 'odontogram_events_patient_visit_idx');
        });
    }

    public function down(): void
    {
        Schema::table('odontogram_events', function (Blueprint $table) {
            $table->dropIndex('odontogram_events_patient_visit_idx');
            $table->dropConstrainedForeignId('visit_diagnosis_id');
            $table->dropConstrainedForeignId('treatment_plan_item_id');
        });

        Schema::table('tooth_definitions', function (Blueprint $table) {
            $table->dropColumn('display_name_en');
        });

        Schema::table('odontogram_conditions', function (Blueprint $table) {
            $table->dropColumn('name_en');
        });
    }
};
