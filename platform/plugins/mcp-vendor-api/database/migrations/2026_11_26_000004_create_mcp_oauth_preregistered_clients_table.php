<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clients an administrator pins to one vendor. Unlike a dynamically registered
 * client, a pre-registered one can only ever authorize the vendor that owns it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_oauth_preregistered_clients')) {
            return;
        }

        Schema::create('mcp_oauth_preregistered_clients', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('vendor_id')->index();
            $table->string('client_id', 64)->unique();
            $table->string('secret_hash', 255)->nullable();
            $table->string('name', 120)->default('');
            $table->json('redirect_uris');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();

            $table->foreign('vendor_id')
                ->references('id')
                ->on('ec_customers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_oauth_preregistered_clients');
    }
};
