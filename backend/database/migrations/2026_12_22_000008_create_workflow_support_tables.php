<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('audit_logs')) Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80);
            $table->string('subject_type', 120)->nullable();
            $table->string('subject_id', 80)->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        if (! Schema::hasTable('parts_requests')) Schema::create('parts_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 20)->default('Pending');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        if (! Schema::hasTable('appointment_waitlist')) Schema::create('appointment_waitlist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->date('preferred_date');
            $table->string('time_slot', 10)->nullable();
            $table->string('status', 20)->default('Waiting');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        if (! Schema::hasTable('repair_work_sessions')) Schema::create('repair_work_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['repair_order_id', 'ended_at']);
        });

        if (! Schema::hasColumn('repair_orders', 'inspection_checklist')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                $table->json('inspection_checklist')->nullable();
            });
        }

        if (! Schema::hasTable('repair_photos')) Schema::create('repair_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('caption', 255)->nullable();
            $table->timestamps();
        });

        if (! Schema::hasTable('reminder_deliveries')) Schema::create('reminder_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained()->cascadeOnDelete();
            $table->string('reminder_type', 40);
            $table->date('sent_date');
            $table->timestamps();
        });
        if (! Schema::hasIndex('reminder_deliveries', 'reminder_order_type_date_uq')) {
            Schema::table('reminder_deliveries', function (Blueprint $table) {
                $table->unique(['repair_order_id', 'reminder_type', 'sent_date'], 'reminder_order_type_date_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_work_sessions');
        Schema::dropIfExists('repair_photos');
        Schema::dropIfExists('reminder_deliveries');
        Schema::dropIfExists('appointment_waitlist');
        Schema::dropIfExists('parts_requests');
        Schema::dropIfExists('audit_logs');
        if (Schema::hasColumn('repair_orders', 'inspection_checklist')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                $table->dropColumn('inspection_checklist');
            });
        }
    }
};
