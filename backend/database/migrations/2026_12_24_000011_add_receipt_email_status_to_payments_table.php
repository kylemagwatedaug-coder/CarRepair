<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('receipt_email_status', 20)->default('not_sent')->after('reference_no');
            $table->timestamp('receipt_email_sent_at')->nullable()->after('receipt_email_status');
            $table->text('receipt_email_error')->nullable()->after('receipt_email_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['receipt_email_status', 'receipt_email_sent_at', 'receipt_email_error']);
        });
    }
};
