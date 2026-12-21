<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dynamically registered OAuth clients (RFC 7591) for the Admin MCP connector.
 *
 * A row exists as soon as ChatGPT, Claude or Gemini registers itself; it grants
 * nothing until an administrator approves the consent screen, which is what pins
 * the client to that administrator account.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_admin_oauth_clients')) {
            return;
        }

        Schema::create('mcp_admin_oauth_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('name', 120)->default('');
            $table->json('redirect_uris');
            $table->string('token_endpoint_auth_method', 40)->default('none');
            $table->string('client_secret_hash', 255)->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_admin_oauth_clients');
    }
};
