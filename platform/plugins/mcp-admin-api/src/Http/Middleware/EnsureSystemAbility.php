<?php

namespace Botble\McpAdminApi\Http\Middleware;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for Platform Admin endpoints.
 *
 * A catalog token (mcp:read/mcp:write/mcp:delete) must never reach settings,
 * appearance, plugins, maintenance mode or ACL management, so every Phase 3
 * route requires the dedicated mcp:system ability as well as the usual
 * method ability: read for GET, write for POST/PATCH, delete for DELETE.
 */
class EnsureSystemAbility
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $systemAbility = (string) config('plugins.mcp-admin-api.general.abilities.system', 'mcp:system');
        $methodAbility = match (true) {
            $request->isMethod('DELETE') => (string) config('plugins.mcp-admin-api.general.abilities.delete', 'mcp:delete'),
            $request->isMethod('GET') => (string) config('plugins.mcp-admin-api.general.abilities.read', 'mcp:read'),
            default => (string) config('plugins.mcp-admin-api.general.abilities.write', 'mcp:write'),
        };

        $token = $user->currentAccessToken();

        if (! $token) {
            return $this->denied($request, $token, $systemAbility);
        }

        if (! $token->can($systemAbility)) {
            return $this->denied($request, $token, $systemAbility);
        }

        if (! $token->can($methodAbility)) {
            return $this->denied($request, $token, $methodAbility);
        }

        return $next($request);
    }

    protected function denied(Request $request, mixed $token, string $requiredAbility): Response
    {
        if (! $request->isMethod('GET')) {
            $this->auditLogger->record($request, [
                'http_status' => 403,
                'target_type' => 'system',
                'target_id' => $request->route('id') ?: ($token instanceof PersonalAccessToken ? $token->getKey() : null),
                'dry_run' => $request->boolean('dry_run', true),
            ]);
        }

        return response()->json([
            'message' => sprintf('The current token is missing the [%s] ability required for platform administration.', $requiredAbility),
            'code' => 'missing_system_ability',
            'required_ability' => $requiredAbility,
            'hint' => 'Mint a token with mcp:system plus mcp:read, mcp:write and mcp:delete for platform work; catalog tokens must not have mcp:system.',
        ], 403);
    }
}
