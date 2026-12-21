<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\ACL\Models\Role;
use Botble\ACL\Models\User;
use Botble\SimpleSlider\Models\SimpleSliderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Platform Admin → roles and Appearance → sliders (D9).
 *
 * Assigning a role changes what an admin account can do, so it is a system
 * change; slider sorting only rewrites the `order` column.
 */
class AccessAdminController extends PanelController
{
    /**
     * POST /system/roles/assign
     */
    public function assignRole(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.edit', 'role_assignment')) {
            return $denied;
        }

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_system_change' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'role_assignment');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $user = User::query()->find((int) $validated['user_id']);
        $role = Role::query()->find((int) $validated['role_id']);

        if (! $user || ! $role) {
            return $this->reject($request, 'role_assignment', null, 'role_assignment_target_missing', 'The user or the role no longer exists.', 404, [], $key);
        }

        if ($user->isSuperUser()) {
            return $this->reject(
                $request,
                'role_assignment',
                (int) $user->getKey(),
                'super_user_role_immutable',
                'A super user holds every permission; their role is not assignable from the MCP.',
                422,
                [],
                $key
            );
        }

        $before = [
            'user_id' => (int) $user->getKey(),
            'roles' => $user->roles()->pluck('roles.id')->map(static fn ($id) => (int) $id)->all(),
        ];
        $after = ['user_id' => (int) $user->getKey(), 'role_id' => (int) $role->getKey()];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'role_assignment', (int) $user->getKey(), $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if ($confirm = $this->systemConfirmationOrFail($request, 'role_assignment', (int) $user->getKey(), $key)) {
            return $confirm;
        }

        $user->roles()->sync([$role->getKey()]);

        $this->auditSuccess($request, 'role_assignment', (int) $user->getKey(), $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * POST /simple-sliders/sorting
     */
    public function sortSlides(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'simple-slider.edit', 'simple_slider_item')) {
            return $denied;
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*' => ['required', 'integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'simple_slider_item');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $ids = array_values(array_map('intval', $validated['items']));
        $existing = SimpleSliderItem::query()->whereIn('id', $ids)->pluck('order', 'id');

        $before = [];
        foreach ($ids as $id) {
            $before[(string) $id] = $existing[$id] ?? null;
        }

        $after = [];
        foreach ($ids as $index => $id) {
            $after[(string) $id] = $index + 1;
        }

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'simple_slider_item', null, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        foreach ($ids as $index => $id) {
            SimpleSliderItem::query()->where('id', $id)->update(['order' => $index + 1]);
        }

        $this->auditSuccess($request, 'simple_slider_item', null, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => ['ordered' => $ids]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }
}
