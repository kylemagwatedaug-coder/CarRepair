<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            $table->string('priority', 20)->default('Normal')->after('status');
            $table->text('vehicle_condition')->nullable()->after('diagnosis');
            $table->text('recommended_services')->nullable()->after('vehicle_condition');
            $table->dateTime('checked_in_at')->nullable()->after('confirmed_at');
            $table->dateTime('checked_out_at')->nullable()->after('closed_at');
        });

        Schema::create('workshop_settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_settings');

        Schema::table('repair_orders', function (Blueprint $table) {
            $table->dropColumn([
                'priority',
                'vehicle_condition',
                'recommended_services',
                'checked_in_at',
                'checked_out_at',
            ]);
        });
    }
};
