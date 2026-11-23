<?php

namespace Botble\McpAdminApi\Services;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Models\McpAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class AuditLogger
{
    /**
     * Write an audit record without ever letting observability break the API.
     */
    public function record(Request $request, array $attributes): ?McpAuditLog
    {
        if (! config('plugins.mcp-admin-api.general.audit.enabled', true)) {
            return null;
        }

        try {
            $user = $request->user();

            $token = $user instanceof User ? $user->currentAccessToken() : null;
            $clientName = $token instanceof PersonalAccessToken ? $token->name : null;

            return McpAuditLog::query()->create([
                'admin_user_id' => $user instanceof User ? $user->getKey() : null,
                'mcp_client' => $clientName,
                'request_id' => $this->requestId($request),
                'method' => strtoupper($request->method()),
                'route' => Str::start($request->path(), '/'),
                'target_type' => $attributes['target_type'] ?? null,
                'target_id' => $attributes['target_id'] ?? null,
                'dry_run' => (bool) ($attributes['dry_run'] ?? false),
                'idempotency_key' => $attributes['idempotency_key'] ?? $request->header('Idempotency-Key'),
                'before_state' => $attributes['before_state'] ?? null,
                'after_state' => $attributes['after_state'] ?? null,
                'http_status' => (int) ($attributes['http_status'] ?? 500),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            return null;
        }
    }

    public function requestId(Request $request): string
    {
        $requestId = trim((string) $request->header('X-Request-Id', ''));

        return $requestId !== '' && strlen($requestId) <= 64 ? $requestId : (string) Str::uuid();
    }
}
