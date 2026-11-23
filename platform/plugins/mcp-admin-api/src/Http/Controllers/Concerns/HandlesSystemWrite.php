<?php

namespace Botble\McpAdminApi\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shared confirmation gates for Platform Admin writes.
 *
 * Platform endpoints change how the whole site behaves (settings, plugin state,
 * maintenance mode, admin accounts), so a live write additionally needs an
 * explicit confirmation flag on top of the idempotency key.
 */
trait HandlesSystemWrite
{
    use HandlesAdminWrite;

    protected function systemConfirmationOrFail(
        Request $request,
        string $targetType,
        ?int $targetId,
        string $idempotencyKey,
        string $field = 'confirm_system_change'
    ): ?JsonResponse {
        if ($request->boolean($field, false)) {
            return null;
        }

        return $this->reject(
            $request,
            $targetType,
            $targetId,
            $field === 'confirm_delete' ? 'delete_confirmation_required' : 'system_confirmation_required',
            sprintf(
                'This changes how the whole site behaves. Resend with %s=true after a human approved it.',
                $field
            ),
            422,
            ['required_field' => $field],
            $idempotencyKey
        );
    }
}
