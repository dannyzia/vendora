<?php

namespace Botble\McpAdminApi\Http\Middleware;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminAbility
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        // DELETE needs its own ability so a write-scoped token can never delete content.
        $requiredAbility = match (true) {
            $request->isMethod('DELETE') => (string) config('plugins.mcp-admin-api.general.abilities.delete', 'mcp:delete'),
            $request->isMethod('GET') => (string) config('plugins.mcp-admin-api.general.abilities.read', 'mcp:read'),
            default => (string) config('plugins.mcp-admin-api.general.abilities.write', 'mcp:write'),
        };

        $token = $user->currentAccessToken();

        if (! $token || ! $token->can($requiredAbility)) {
            if (! $request->isMethod('GET')) {
                $this->auditLogger->record($request, [
                    'http_status' => 403,
                    'target_type' => $request->route('resource')
                        ? (string) $request->route('resource')
                        : ($request->route('id') ? 'product' : 'sanctum_token'),
                    'target_id' => $request->route('id') ?: ($token instanceof PersonalAccessToken ? $token->getKey() : null),
                ]);
            }

            return response()->json([
                'message' => sprintf('The current token is missing the [%s] ability.', $requiredAbility),
                'code' => 'missing_token_ability',
                'required_ability' => $requiredAbility,
            ], 403);
        }

        return $next($request);
    }
}
