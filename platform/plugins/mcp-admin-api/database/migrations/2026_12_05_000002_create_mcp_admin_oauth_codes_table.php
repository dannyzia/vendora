<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single-use authorization codes. Only the SHA-256 hash is stored, so a database
 * read cannot replay a live code. Every row carries the administrator it was
 * issued for and the PKCE challenge the token endpoint must verify.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_admin_oauth_codes')) {
            return;
        }

        Schema::create('mcp_admin_oauth_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->string('client_id', 64)->index();
            $table->string('family_id', 64)->index();
            $table->unsignedBigInteger('user_id');
            $table->string('redirect_uri', 500);
            $table->string('scope', 255)->default('mcp:read');
            $table->string('code_challenge', 128);
            $table->string('code_challenge_method', 10)->default('S256');
            $table->string('resource', 255)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_admin_oauth_codes');
    }
};
