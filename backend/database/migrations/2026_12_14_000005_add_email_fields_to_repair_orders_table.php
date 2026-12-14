<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            $table->timestamp('email_sent_at')->nullable()->after('sms_status');
            $table->string('email_status', 40)->nullable()->after('email_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            $table->dropColumn(['email_sent_at', 'email_status']);
        });
    }
};
