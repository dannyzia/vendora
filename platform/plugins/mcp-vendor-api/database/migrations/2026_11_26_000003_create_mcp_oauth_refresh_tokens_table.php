<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotating refresh tokens grouped into a family. Hashes only; presenting a token
 * that was already rotated (consumed_at set) revokes the whole family.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_oauth_refresh_tokens')) {
            return;
        }

        Schema::create('mcp_oauth_refresh_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->string('family_id', 64)->index();
            $table->string('client_id', 64)->index();
            $table->unsignedBigInteger('vendor_id');
            $table->string('scope', 255)->default('vendor:read');
            $table->unsignedBigInteger('access_token_id')->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'revoked_at']);

            $table->foreign('vendor_id')
                ->references('id')
                ->on('ec_customers')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_oauth_refresh_tokens');
    }
};
