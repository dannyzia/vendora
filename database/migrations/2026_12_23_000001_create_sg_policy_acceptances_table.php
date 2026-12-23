<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sg_policy_acceptances')) {
            Schema::create('sg_policy_acceptances', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('customer_id')->constrained('ec_customers')->cascadeOnDelete();
                $table->foreignId('store_id')->nullable()->constrained('mp_stores')->nullOnDelete();
                $table->string('policy_version', 20);
                $table->timestamp('accepted_at');
                $table->timestamps();
                $table->index(['customer_id', 'policy_version']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sg_policy_acceptances');
    }
};
