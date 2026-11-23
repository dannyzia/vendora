<?php

namespace Botble\McpAdminApi\Http\Controllers\Concerns;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shared write pipeline: Botble permission, idempotency key, replay and audit.
 *
 * Controllers using this trait must inject AuditLogger as $this->auditLogger and
 * IdempotencyService as $this->idempotency.
 */
trait HandlesAdminWrite
{
    protected function adminAllows(Request $request, ?string $permission): bool
    {
        if ($permission === null) {
            return true;
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->isSuperUser() || $user->hasPermission($permission);
    }

    protected function denyMissingPermission(
        Request $request,
        ?string $permission,
        string $targetType,
        ?int $targetId = null
    ): ?JsonResponse {
        if ($this->adminAllows($request, $permission)) {
            return null;
        }

        $this->auditLogger->record($request, [
            'http_status' => 403,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ]);

        return $this->errorResponse(
            'missing_admin_permission',
            sprintf('The admin account is missing the [%s] permission.', (string) $permission),
            403,
            ['required_permission' => $permission]
        );
    }

    /**
     * @return string|JsonResponse The key, or the 422 response to return.
     */
    protected function idempotencyKeyOrFail(Request $request, string $targetType, ?int $targetId = null): string|JsonResponse
    {
        $key = $this->idempotency->key($request);

        if ($key !== null) {
            return $key;
        }

        $this->auditLogger->record($request, [
            'http_status' => 422,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'dry_run' => $request->boolean('dry_run', true),
        ]);

        return $this->errorResponse(
            'idempotency_key_required',
            'The Idempotency-Key header is required for write requests.',
            422
        );
    }

    protected function replayResponse(Request $request, string $idempotencyKey): ?JsonResponse
    {
        $cached = $this->idempotency->get($request, $idempotencyKey);

        if (! $cached) {
            return null;
        }

        return response()
            ->json($cached['body'], $cached['status'])
            ->header('Idempotency-Replayed', 'true');
    }

    /**
     * Audit a rejected write (validation rules that the FormRequest cannot express,
     * a confirmation gate, a not-found record) and build its response.
     *
     * @param  array<string, mixed>  $meta
     */
    protected function reject(
        Request $request,
        string $targetType,
        ?int $targetId,
        string $code,
        string $message,
        int $status,
        array $meta = [],
        ?string $idempotencyKey = null
    ): JsonResponse {
        $this->auditLogger->record($request, [
            'http_status' => $status,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'dry_run' => $request->boolean('dry_run', true),
            'idempotency_key' => $idempotencyKey,
        ]);

        return $this->errorResponse($code, $message, $status, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function errorResponse(string $code, string $message, int $status, array $meta = []): JsonResponse
    {
        return response()->json(array_merge([
            'message' => $message,
            'code' => $code,
        ], $meta), $status);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    protected function auditSuccess(
        Request $request,
        string $targetType,
        ?int $targetId,
        string $idempotencyKey,
        bool $dryRun,
        array $before = [],
        array $after = []
    ): void {
        $this->auditLogger->record($request, [
            'http_status' => 200,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'dry_run' => $dryRun,
            'idempotency_key' => $idempotencyKey,
            'before_state' => $before === [] ? null : $before,
            'after_state' => $after === [] ? null : $after,
        ]);
    }
}
