<?php

namespace Botble\McpAdminApi\Http\Middleware;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    public function __construct(protected AuditLogger $auditLogger) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->isSuperUser() || $user->hasPermission($permission)) {
            return $next($request);
        }

        if (! $request->isMethod('GET')) {
            $this->auditLogger->record($request, [
                'http_status' => 403,
                'target_type' => $request->route('id') ? 'product' : 'permission',
                'target_id' => $request->route('id'),
            ]);
        }

        return response()->json([
            'message' => sprintf('The admin account is missing the [%s] permission.', $permission),
            'code' => 'missing_admin_permission',
            'required_permission' => $permission,
        ], 403);
    }
}
