<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            if (! Schema::hasColumn('vehicles', 'vehicle_type')) {
                $table->string('vehicle_type', 60)->nullable();
            }
        });

        Schema::table('repair_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('repair_orders', 'source')) {
                $table->string('source', 20)->default('Booking')->index();
            }
            if (! Schema::hasColumn('repair_orders', 'arrived_at')) {
                $table->dateTime('arrived_at')->nullable();
            }
            if (! Schema::hasColumn('repair_orders', 'estimated_completion_at')) {
                $table->dateTime('estimated_completion_at')->nullable();
            }
            if (! Schema::hasColumn('repair_orders', 'walk_in_request_key')) {
                $table->uuid('walk_in_request_key')->nullable()->unique('repair_orders_walkin_key_unique');
            }
        });

        DB::table('repair_orders')->whereNull('appointment_at')->update(['source' => 'Walk-in']);
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table) {
            foreach (['source', 'arrived_at', 'estimated_completion_at', 'walk_in_request_key'] as $column) {
                if (Schema::hasColumn('repair_orders', $column)) $table->dropColumn($column);
            }
        });
        Schema::table('vehicles', function (Blueprint $table) {
            if (Schema::hasColumn('vehicles', 'vehicle_type')) $table->dropColumn('vehicle_type');
        });
    }
};
