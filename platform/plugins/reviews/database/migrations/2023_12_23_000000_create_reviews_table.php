<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->tinyInteger('star');
            $table->text('comment')->nullable();
            $table->string('reference_type', 255)->index(); // Polymorphic type
            $table->unsignedBigInteger('reference_id')->index(); // Polymorphic ID
            $table->string('customer_name');
            $table->string('customer_email');
            $table->string('status', 60)->default('published');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
