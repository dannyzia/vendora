<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ali_express_import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('url');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('status')->default('pending'); // success, failed, skipped
            $table->text('error_message')->nullable();
            $table->integer('imported_images_count')->default(0);
            $table->integer('imported_variants_count')->default(0);
            $table->timestamps();

            $table->foreign('product_id')
                ->references('id')
                ->on('ec_products')
                ->cascadeOnDelete();

            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ali_express_import_logs');
    }
};
