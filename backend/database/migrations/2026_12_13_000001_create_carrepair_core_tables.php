<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('full_name');
            $table->string('phone', 30)->nullable();
            $table->string('email')->unique();
            $table->string('position');
            $table->date('hire_date')->nullable();
            $table->enum('status', ['Active', 'Inactive'])->default('Active');
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable()->index();
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('plate_no')->unique();
            $table->string('vin', 60)->nullable()->unique();
            $table->string('make');
            $table->string('model');
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('mileage')->default(0);
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('labor_hours', 8, 2)->default(0);
            $table->decimal('base_price', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_no', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->timestamps();
        });

        Schema::create('parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sku', 60)->unique();
            $table->string('name');
            $table->unsignedInteger('stock_qty')->default(0);
            $table->unsignedInteger('reorder_level')->default(0);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('repair_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('mechanic_id')->nullable()->references('id')->on('employees')->nullOnDelete();
            $table->dateTime('appointment_at')->nullable();
            $table->dateTime('opened_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->enum('status', [
                'Pending',
                'Diagnosing',
                'Waiting Approval',
                'In Progress',
                'Quality Check',
                'Ready for Pickup',
                'Completed',
                'Cancelled',
            ])->default('Pending');
            $table->text('diagnosis')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('labor_total', 12, 2)->default(0);
            $table->decimal('parts_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('repair_order_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->decimal('hours_billed', 8, 2)->default(0);
            $table->decimal('price', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['repair_order_id', 'service_id']);
        });

        Schema::create('repair_order_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->timestamps();
            $table->unique(['repair_order_id', 'part_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->unique()->constrained()->restrictOnDelete();
            $table->date('issued_at');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->enum('status', ['Unpaid', 'Partially Paid', 'Paid', 'Void'])->default('Unpaid');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->date('paid_at');
            $table->decimal('amount', 12, 2);
            $table->enum('method', ['Cash', 'GCash', 'Card', 'Bank Transfer']);
            $table->string('reference_no')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $tables = [
            'payments',
            'invoices',
            'repair_order_parts',
            'repair_order_services',
            'repair_orders',
            'parts',
            'suppliers',
            'services',
            'vehicles',
            'customers',
            'employees',
        ];

        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
