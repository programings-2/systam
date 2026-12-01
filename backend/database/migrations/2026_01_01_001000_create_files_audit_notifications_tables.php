<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_objects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('storage_disk', 32)->default('local');
            $table->string('storage_key');
            $table->string('original_name');
            $table->string('mime_type', 128);
            $table->bigInteger('size_bytes');
            $table->string('checksum_sha256', 64);
            $table->boolean('is_private')->default(true);
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('patient_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('file_object_id')->constrained('file_objects');
            $table->string('category', 32)->default('document');
            $table->string('description')->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['tenant_id', 'patient_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('channel', 20)->default('in_app');
            $table->string('template_key', 64);
            $table->jsonb('payload')->default('{}');
            $table->string('status', 20)->default('pending');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'user_id', 'status']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('event_key', 64);
            $table->boolean('enabled')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'user_id', 'channel', 'event_key']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_type', 24)->default('user');
            $table->string('action', 96);
            $table->string('entity_type', 96)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->foreignUuid('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at')->nullable();
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'action']);
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'notification_preferences', 'notifications', 'patient_files', 'file_objects'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
