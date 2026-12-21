<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotating refresh tokens grouped into a family. Hashes only; presenting a token
 * that was already rotated revokes the whole family, access tokens included.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_admin_oauth_refresh_tokens')) {
            return;
        }

        Schema::create('mcp_admin_oauth_refresh_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->string('family_id', 64)->index();
            $table->string('client_id', 64)->index();
            $table->unsignedBigInteger('user_id');
            $table->string('scope', 255)->default('mcp:read');
            $table->unsignedBigInteger('access_token_id')->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_admin_oauth_refresh_tokens');
    }
};
