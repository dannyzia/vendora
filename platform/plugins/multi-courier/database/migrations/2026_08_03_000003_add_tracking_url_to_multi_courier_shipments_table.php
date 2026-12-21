<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('multi_courier_shipments')) {
            return;
        }

        Schema::table('multi_courier_shipments', function (Blueprint $table): void {
            if (! Schema::hasColumn('multi_courier_shipments', 'tracking_url')) {
                $table->text('tracking_url')->nullable()->after('tracking_code');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('multi_courier_shipments') && Schema::hasColumn('multi_courier_shipments', 'tracking_url')) {
            Schema::table('multi_courier_shipments', function (Blueprint $table): void {
                $table->dropColumn('tracking_url');
            });
        }
    }
};
