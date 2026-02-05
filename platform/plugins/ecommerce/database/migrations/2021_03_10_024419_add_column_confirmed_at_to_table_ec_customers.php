<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('ec_customers', 'confirmed_at')) {
            Schema::table('ec_customers', function (Blueprint $table): void {
                $table->dateTime('confirmed_at')->nullable();
                $table->string('email_verify_token', 120)->nullable();
            });

            DB::table('ec_customers')->whereNull('confirmed_at')->update(['confirmed_at' => Carbon::now()]);
        }
    }

    public function down(): void
    {
        Schema::table('ec_customers', function (Blueprint $table): void {
            $table->dropColumn(['confirmed_at', 'email_verify_token']);
        });
    }
};
