<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\ACL\Models\Role;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Admin roles and their permission flags.
 *
 * Permission flags are validated against Botble's own catalogue
 * (Role::getAvailablePermissions) so an unknown key can never be stored.
 */
class RoleController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.index', 'role')) {
            return $denied;
        }

        $roles = Role::query()->withCount('users')->orderBy('name')->get()
            ->map(fn (Role $role): array => $this->snapshot($role))
            ->all();

        $payload = [
            'count' => count($roles),
            'roles' => $roles,
        ];

        if ($request->boolean('include_available_permissions', false)) {
            $payload['available_permissions'] = $this->availablePermissions();
        }

        return response()->json($payload);
    }

    public function permissions(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.index', 'permission')) {
            return $denied;
        }

        return response()->json([
            'count' => count($this->availablePermissions()),
            'permissions' => $this->availablePermissions(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.index', 'role', $id)) {
            return $denied;
        }

        $role = Role::query()->withCount('users')->find($id);

        if (! $role) {
            return $this->errorResponse('role_not_found', sprintf('No role with id %d.', $id), 404);
        }

        return response()->json([
            'data' => $this->snapshot($role),
            'available_permissions' => $this->availablePermissions(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.create', 'role')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'role');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $name = (string) $request->input('name', '');

        if (trim($name) === '') {
            return $this->reject($request, 'role', null, 'name_required', 'A role name is required.', 422, [], $key);
        }

        $permissions = $this->permissionsPayload($request, $key);

        if ($permissions instanceof JsonResponse) {
            return $permissions;
        }

        $payload = [
            'name' => $name,
            'description' => $request->input('description'),
            'permissions' => $permissions,
            'is_default' => $request->boolean('is_default', false),
        ];

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'role', null, $key, true, [], $payload);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $payload,
                'data' => $payload,
            ]);
        }

        $role = new Role;
        $role->fill([
            'name' => $name,
            'description' => $payload['description'],
            'permissions' => $permissions,
            'is_default' => $payload['is_default'],
        ]);
        $role->save();

        $this->auditSuccess($request, 'role', (int) $role->getKey(), $key, false, [], $this->snapshot($role));

        $result = [
            'dry_run' => false,
            'before' => null,
            'after' => $this->snapshot($role),
            'data' => $this->snapshot($role),
        ];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.edit', 'role', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'role', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $role = Role::query()->find($id);

        if (! $role) {
            return $this->reject($request, 'role', $id, 'role_not_found', sprintf('No role with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($role);
        $changes = [];

        if ($request->has('name')) {
            $name = (string) $request->input('name');

            if (trim($name) === '') {
                return $this->reject($request, 'role', $id, 'name_required', 'A role name cannot be empty.', 422, [], $key);
            }

            $changes['name'] = $name;
        }

        if ($request->has('description')) {
            $changes['description'] = $request->input('description');
        }

        if ($request->has('is_default')) {
            $changes['is_default'] = $request->boolean('is_default');
        }

        if ($request->has('permissions')) {
            $permissions = $this->permissionsPayload($request, $key);

            if ($permissions instanceof JsonResponse) {
                return $permissions;
            }

            $changes['permissions'] = $permissions;
        }

        if ($changes === []) {
            return $this->reject($request, 'role', $id, 'nothing_to_update', 'Provide at least one role field.', 422, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);
        $after = array_merge($before, $changes);

        if ($dryRun) {
            $this->auditSuccess($request, 'role', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $role->fill($changes);
        $role->save();
        $role->refresh();

        $this->auditSuccess($request, 'role', $id, $key, false, $before, $this->snapshot($role));

        $result = [
            'dry_run' => false,
            'before' => $before,
            'after' => $this->snapshot($role),
            'data' => $this->snapshot($role),
        ];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'roles.destroy', 'role', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'role', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $role = Role::query()->withCount('users')->find($id);

        if (! $role) {
            return $this->reject($request, 'role', $id, 'role_not_found', sprintf('No role with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($role);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'role', $id, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'role', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['deleted' => false, 'id' => $id],
            ]);
        }

        $role->delete();

        $this->auditSuccess($request, 'role', $id, $key, false, $before, []);

        $result = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['deleted' => true, 'id' => $id],
        ];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    protected function permissionsPayload(Request $request, string $key): array|JsonResponse
    {
        $permissions = $request->input('permissions', []);

        if ($permissions === null) {
            return [];
        }

        if (! is_array($permissions)) {
            return $this->reject($request, 'role', null, 'invalid_permissions', 'permissions must be an object of flag => true.', 422, [], $key);
        }

        $known = array_keys($this->availablePermissions());
        $unknown = array_values(array_diff(array_map('strval', array_keys($permissions)), $known));

        if ($unknown !== []) {
            return $this->reject(
                $request,
                'role',
                null,
                'unknown_permissions',
                'Unknown permission flags: '.implode(', ', $unknown).'. Read GET /system/permissions for the real flags.',
                422,
                ['unknown' => $unknown],
                $key
            );
        }

        $result = [];

        foreach ($permissions as $flag => $value) {
            if ((bool) $value) {
                $result[(string) $flag] = true;
            }
        }

        return $result;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function availablePermissions(): array
    {
        $defaults = [
            'superuser' => ['name' => 'Super User', 'flag' => 'superuser'],
        ];

        try {
            $permissions = (new Role)->getAvailablePermissions();
        } catch (\Throwable) {
            $permissions = [];
        }

        return array_merge($defaults, $permissions);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Role $role): array
    {
        $raw = $role->getAttributes()['permissions'] ?? null;

        return [
            'id' => (int) $role->getKey(),
            'name' => (string) $role->name,
            'slug' => $role->slug,
            'description' => $role->description,
            'permissions' => is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []),
            'is_default' => (bool) $role->is_default,
            'users_count' => (int) ($role->users_count ?? $role->users()->count()),
        ];
    }
}
