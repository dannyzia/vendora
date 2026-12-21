<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Keep activation safe when the table survived a previous uninstall.
        if (Schema::hasTable('multi_courier_fraud_checks')) {
            return;
        }

        Schema::create('multi_courier_fraud_checks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('phone', 30)->index();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('success')->default(0);
            $table->unsignedInteger('cancel')->default(0);
            $table->decimal('success_rate', 5, 2)->default(0);
            $table->string('risk', 20)->default('unknown');
            $table->json('breakdown')->nullable();
            $table->json('raw_response')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('multi_courier_fraud_checks');
    }
};
