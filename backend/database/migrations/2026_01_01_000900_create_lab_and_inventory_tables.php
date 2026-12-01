<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dental_labs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });

        Schema::create('lab_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('patient_id')->constrained();
            $table->foreignUuid('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('lab_id')->nullable()->constrained('dental_labs')->nullOnDelete();
            $table->string('case_number', 32);
            $table->string('case_type');
            $table->string('teeth', 64)->nullable();
            $table->string('shade', 32)->nullable();
            $table->text('instructions')->nullable();
            $table->string('status', 24)->default('new');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('expected_at')->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->decimal('cost', 12, 2)->default(0);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'case_number']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
        });

        Schema::create('inventory_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 32);
            $table->string('name');
            $table->string('category')->nullable();
            $table->string('unit', 16)->default('unit');
            $table->decimal('reorder_level', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'sku']);
        });

        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->string('batch_number', 64)->nullable();
            $table->decimal('quantity_received', 12, 2);
            $table->decimal('quantity_remaining', 12, 2);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->date('expires_on')->nullable();
            $table->timestampTz('received_at');
            $table->timestampsTz();
            $table->index(['tenant_id', 'item_id', 'branch_id']);
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignUuid('batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->string('movement_type', 24);
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->string('reference_type', 32)->nullable();
            $table->uuid('reference_id')->nullable();
            $table->text('reason')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->nullable();
            $table->index(['tenant_id', 'item_id', 'created_at']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained();
            $table->foreignUuid('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('order_number', 32);
            $table->string('status', 20)->default('draft');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestampTz('ordered_at')->nullable();
            $table->timestampTz('received_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'order_number']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('inventory_items');
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('received_quantity', 12, 2)->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['purchase_order_items', 'purchase_orders', 'inventory_movements', 'inventory_batches',
                  'inventory_items', 'suppliers', 'lab_cases', 'dental_labs'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
