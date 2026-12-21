<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('company_info')) {
            Schema::create('company_info', function (Blueprint $table) {
                $table->id();
                $table->string('company_name')->nullable();
                $table->text('company_address')->nullable();
                $table->string('company_phone', 50)->nullable();
                $table->string('company_email', 100)->nullable();
                $table->string('company_website', 255)->nullable();
                $table->string('tax_office', 100)->nullable();
                $table->string('tax_number', 50)->nullable();
                $table->string('company_logo')->nullable();
                $table->string('bank_name', 100)->nullable();
                $table->string('bank_account', 50)->nullable();
                $table->string('iban', 50)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_info');
    }
};


