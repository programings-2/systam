<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('is_override')->default(false);
            $table->text('override_reason')->nullable();
        });

        DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS appointments_doctor_no_overlap');
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS appointments_room_no_overlap');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_doctor_no_overlap EXCLUDE USING gist (doctor_user_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (status NOT IN ('cancelled', 'no_show') AND NOT is_override)");
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_room_no_overlap EXCLUDE USING gist (room_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (room_id IS NOT NULL AND status NOT IN ('cancelled', 'no_show') AND NOT is_override)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS appointments_doctor_no_overlap');
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS appointments_room_no_overlap');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_doctor_no_overlap EXCLUDE USING gist (doctor_user_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (status NOT IN ('cancelled', 'no_show'))");
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_room_no_overlap EXCLUDE USING gist (room_id WITH =, tstzrange(starts_at, ends_at) WITH &&) WHERE (room_id IS NOT NULL AND status NOT IN ('cancelled', 'no_show'))");

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['is_override', 'override_reason']);
        });
    }
};
