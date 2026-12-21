<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\AuditLog\Models\AuditHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform Admin → Audit log (D9): delete one row or clear the log.
 *
 * The log is the record of what admins did, so a clear is a system change and
 * needs a second confirmation flag on top of the idempotency key.
 */
class AuditLogAdminController extends PanelController
{
    protected const PERMISSION = 'audit-log.index';

    public function destroy(Request $request, int $auditLog): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'audit_log', $auditLog)) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'audit_log', $auditLog);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $record = AuditHistory::query()->find($auditLog);

        if (! $record) {
            return $this->reject($request, 'audit_log', $auditLog, 'audit_log_not_found', sprintf('No audit log row with id %d.', $auditLog), 404, [], $key);
        }

        $before = ['id' => (int) $record->getKey(), 'action' => $record->action, 'created_at' => $record->created_at?->toIso8601String()];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'audit_log', $auditLog, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'audit_log',
                $auditLog,
                'delete_confirmation_required',
                'Deleting an audit row removes evidence of what happened. Resend with confirm_delete=true after a human approved it.',
                422,
                ['required_field' => 'confirm_delete'],
                $key
            );
        }

        $record->delete();

        $this->auditSuccess($request, 'audit_log', $auditLog, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['id' => $auditLog, 'deleted' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'audit_log')) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'audit_log');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $count = AuditHistory::query()->count();
        $before = ['rows' => $count];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'audit_log', null, $key, true, $before, []);

            return $this->writeResponse(true, $before, ['rows' => 0]);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'audit_log',
                null,
                'delete_confirmation_required',
                sprintf('This clears all %d audit rows. Resend with confirm_delete=true after a human approved it.', $count),
                422,
                ['required_field' => 'confirm_delete', 'rows' => $count],
                $key
            );
        }

        AuditHistory::query()->truncate();

        $after = ['rows' => 0];
        $this->auditSuccess($request, 'audit_log', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
