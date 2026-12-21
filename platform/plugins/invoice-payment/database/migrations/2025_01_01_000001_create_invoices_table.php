<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoices')) {
            Schema::create('invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number', 50)->unique();
                $table->date('invoice_date');
                $table->date('due_date');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->morphs('customer');
                $table->decimal('amount', 15, 2);
                $table->string('title');
                $table->text('description')->nullable();
                $table->text('notes')->nullable();
                $table->string('payment_code', 32)->unique();
                $table->enum('status', ['pending', 'paid', 'cancelled'])->default('pending');
                $table->timestamp('paid_at')->nullable();
                $table->string('payment_provider_id')->nullable();
                $table->unsignedBigInteger('currency_id')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index('payment_code');
                $table->index('status');
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};

