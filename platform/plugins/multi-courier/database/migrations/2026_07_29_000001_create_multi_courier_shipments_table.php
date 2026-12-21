<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // A previous plugin build may have created this table before Botble
        // recorded the migration. In that case activation must be idempotent.
        if (Schema::hasTable('multi_courier_shipments')) {
            return;
        }

        Schema::create('multi_courier_shipments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->string('courier', 30);
            $table->string('merchant_order_id')->nullable()->index();
            $table->string('consignment_id')->nullable()->index();
            $table->string('tracking_code')->nullable();
            $table->string('status', 80)->default('pending');
            $table->decimal('cod_amount', 15, 2)->default(0);
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'courier']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('multi_courier_shipments');
    }
};
