<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dynamically registered OAuth clients (RFC 7591). A vendor is bound to the client
 * only when they approve the consent screen; until then vendor_id stays null and
 * the unused row is prunable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_oauth_clients')) {
            return;
        }

        Schema::create('mcp_oauth_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('name', 120)->default('');
            $table->json('redirect_uris');
            $table->string('token_endpoint_auth_method', 40)->default('none');
            $table->string('client_secret_hash', 255)->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_oauth_clients');
    }
};
