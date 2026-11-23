<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mcp_admin_audit_logs')) {
            return;
        }

        Schema::create('mcp_admin_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_user_id')->nullable()->index();
            $table->string('mcp_client', 120)->nullable();
            $table->string('request_id', 64)->nullable()->index();
            $table->string('method', 10);
            $table->string('route', 255);
            $table->string('target_type', 60)->nullable();
            $table->string('target_id', 60)->nullable();
            $table->boolean('dry_run')->default(false);
            $table->string('idempotency_key', 120)->nullable();
            $table->json('before_state')->nullable();
            $table->json('after_state')->nullable();
            $table->unsignedSmallInteger('http_status');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_admin_audit_logs');
    }
};
