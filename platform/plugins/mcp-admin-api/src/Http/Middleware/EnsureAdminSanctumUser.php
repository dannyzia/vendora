<?php

namespace Botble\McpAdminApi\Http\Middleware;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminSanctumUser
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            if (! $request->isMethod('GET')) {
                $this->auditLogger->record($request, [
                    'http_status' => 403,
                    'target_type' => $request->route('id') ? 'product' : 'sanctum_token',
                    'target_id' => $request->route('id') ?: $user?->getAuthIdentifier(),
                ]);
            }

            return response()->json([
                'message' => 'This endpoint requires an admin access token.',
                'code' => 'admin_token_required',
            ], 403);
        }

        return $next($request);
    }
}
