<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            $table->enum('status', [
                'Pending',
                'Confirmed',
                'Diagnosing',
                'Waiting Approval',
                'In Progress',
                'Quality Check',
                'Ready for Pickup',
                'Completed',
                'Cancelled',
            ])->default('Pending')->change();

            $table->timestamp('confirmed_at')->nullable()->after('closed_at');
            $table->timestamp('sms_sent_at')->nullable()->after('confirmed_at');
            $table->string('sms_status', 40)->nullable()->after('sms_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            $table->dropColumn(['confirmed_at', 'sms_sent_at', 'sms_status']);
            $table->enum('status', [
                'Pending',
                'Diagnosing',
                'Waiting Approval',
                'In Progress',
                'Quality Check',
                'Ready for Pickup',
                'Completed',
                'Cancelled',
            ])->default('Pending')->change();
        });
    }
};
