<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\ACL\Models\Role;
use Botble\ACL\Models\User;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Admin accounts.
 *
 * Passwords are write-only; `password` and `remember_token` are never serialized.
 * Two anti-lockout rules are enforced: the last super admin can never be deleted
 * or demoted, and the authenticated admin can never delete itself.
 */
class UserController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.index', 'user')) {
            return $denied;
        }

        $query = User::query()->with('roles');

        if ($search = (string) $request->query('search', '')) {
            $query->where(function ($query) use ($search): void {
                $query->where('email', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('first_name', 'like', '%'.$search.'%')
                    ->orWhere('last_name', 'like', '%'.$search.'%');
            });
        }

        if ($request->filled('role_id')) {
            $query->whereHas('roles', fn ($query) => $query->where('roles.id', (int) $request->query('role_id')));
        }

        $total = (clone $query)->count();
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $page = max((int) $request->query('page', 1), 1);

        $users = $query->orderBy('id')->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return response()->json([
            'count' => $users->count(),
            'total' => $total,
            'per_page' => $perPage,
            'page' => $page,
            'users' => $users->map(fn (User $user): array => $this->snapshot($user))->all(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.index', 'user', $id)) {
            return $denied;
        }

        $user = User::query()->with('roles')->find($id);

        if (! $user) {
            return $this->errorResponse('user_not_found', sprintf('No admin user with id %d.', $id), 404);
        }

        return response()->json(['data' => $this->snapshot($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.create', 'user')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'user');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $email = (string) $request->input('email', '');
        $password = (string) $request->input('password', '');

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->reject($request, 'user', null, 'invalid_email', 'A valid email is required.', 422, [], $key);
        }

        if (mb_strlen($password) < 8) {
            return $this->reject($request, 'user', null, 'invalid_password', 'The password must be at least 8 characters.', 422, [], $key);
        }

        if (User::query()->where('email', $email)->exists()) {
            return $this->reject($request, 'user', null, 'email_taken', sprintf('An admin with email [%s] already exists.', $email), 409, [], $key);
        }

        $superUser = $request->boolean('super_user', false);
        $roles = $this->roleIds($request, $key);

        if ($roles instanceof JsonResponse) {
            return $roles;
        }

        $payload = [
            'username' => (string) $request->input('username', $email),
            'email' => $email,
            'first_name' => (string) $request->input('first_name', ''),
            'last_name' => (string) $request->input('last_name', ''),
            'phone' => $request->input('phone'),
            'super_user' => $superUser,
            'roles' => $roles,
            'password' => '[WRITE-ONLY]',
        ];

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'user', null, $key, true, [], $payload);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $payload,
                'data' => $payload,
            ]);
        }

        if ($superUser) {
            if ($gate = $this->systemConfirmationOrFail($request, 'user', null, $key)) {
                return $gate;
            }
        }

        $user = new User;
        $user->fill([
            'username' => $payload['username'],
            'email' => $email,
            'first_name' => $payload['first_name'],
            'last_name' => $payload['last_name'],
            'phone' => $payload['phone'],
            'super_user' => $superUser,
            'password' => Hash::make($password),
        ]);
        $user->save();

        $user->roles()->sync($roles);

        $this->auditSuccess($request, 'user', (int) $user->getKey(), $key, false, [], $this->snapshot($user->fresh('roles')));

        $result = [
            'dry_run' => false,
            'before' => null,
            'after' => $this->snapshot($user->fresh('roles')),
            'data' => $this->snapshot($user->fresh('roles')),
        ];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.edit', 'user', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'user', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $user = User::query()->with('roles')->find($id);

        if (! $user) {
            return $this->reject($request, 'user', $id, 'user_not_found', sprintf('No admin user with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($user);
        $changes = [];

        foreach (['username', 'email', 'first_name', 'last_name', 'phone'] as $field) {
            if ($request->has($field)) {
                $changes[$field] = $request->input($field);
            }
        }

        if (isset($changes['email']) && ! filter_var((string) $changes['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->reject($request, 'user', $id, 'invalid_email', 'The email is not valid.', 422, [], $key);
        }

        if ($request->filled('password')) {
            if (mb_strlen((string) $request->input('password')) < 8) {
                return $this->reject($request, 'user', $id, 'invalid_password', 'The password must be at least 8 characters.', 422, [], $key);
            }

            $changes['password'] = Hash::make((string) $request->input('password'));
        }

        $demoting = false;

        if ($request->has('super_user')) {
            $superUser = $request->boolean('super_user');
            $demoting = $user->super_user && ! $superUser;
            $changes['super_user'] = $superUser;

            if ($demoting && $this->superAdminCount() <= 1) {
                return $this->reject(
                    $request,
                    'user',
                    $id,
                    'last_super_admin_protected',
                    'This is the last super admin: it cannot be demoted. Promote another admin first.',
                    409,
                    ['super_admin_count' => 1],
                    $key
                );
            }
        }

        $roles = null;

        if ($request->has('roles')) {
            $roles = $this->roleIds($request, $key);

            if ($roles instanceof JsonResponse) {
                return $roles;
            }
        }

        if ($changes === [] && $roles === null) {
            return $this->reject($request, 'user', $id, 'nothing_to_update', 'Provide at least one field to update.', 422, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);

        $after = array_merge($before, array_map(
            fn (mixed $value, string $field): mixed => $field === 'password' ? '[WRITE-ONLY]' : $value,
            $changes,
            array_keys($changes)
        ));

        if ($roles !== null) {
            $after['roles'] = $roles;
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'user', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        if (($demoting || ! empty($changes['super_user'])) && ($gate = $this->systemConfirmationOrFail($request, 'user', $id, $key))) {
            return $gate;
        }

        $user->fill($changes);
        $user->save();

        if ($roles !== null) {
            $user->roles()->sync($roles);
        }

        $this->auditSuccess($request, 'user', $id, $key, false, $before, $this->snapshot($user->fresh('roles')));

        $result = [
            'dry_run' => false,
            'before' => $before,
            'after' => $this->snapshot($user->fresh('roles')),
            'data' => $this->snapshot($user->fresh('roles')),
        ];

        $this->idempotency->put($request, $key, 200, $result);

        return response()->json($result);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.destroy', 'user', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'user', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $user = User::query()->with('roles')->find($id);

        if (! $user) {
            return $this->reject($request, 'user', $id, 'user_not_found', sprintf('No admin user with id %d.', $id), 404, [], $key);
        }

        /** @var User $actor */
        $actor = $request->user();

        if ((int) $actor->getKey() === $id) {
            return $this->reject(
                $request,
                'user',
                $id,
                'self_user_protected',
                'The authenticated admin cannot delete its own account.',
                409,
                [],
                $key
            );
        }

        if ($user->isSuperUser() && $this->superAdminCount() <= 1) {
            return $this->reject(
                $request,
                'user',
                $id,
                'last_super_admin_protected',
                'This is the last super admin and cannot be deleted. Promote another admin first.',
                409,
                ['super_admin_count' => 1],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'user', $id, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        $before = $this->snapshot($user);

        if ($dryRun) {
            $this->auditSuccess($request, 'user', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['deleted' => false, 'id' => $id],
            ]);
        }

        $user->delete();
        $user->tokens()->delete();

        $this->auditSuccess($request, 'user', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['deleted' => true, 'id' => $id],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return int[]|JsonResponse
     */
    protected function roleIds(Request $request, string $key): array|JsonResponse
    {
        $roles = $request->input('roles', []);

        if ($roles === null) {
            return [];
        }

        if (! is_array($roles)) {
            return $this->reject($request, 'user', null, 'invalid_roles', 'roles must be an array of role ids.', 422, [], $key);
        }

        $ids = array_values(array_unique(array_map('intval', $roles)));

        if ($ids === []) {
            return [];
        }

        $found = Role::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $missing = array_values(array_diff($ids, $found));

        if ($missing !== []) {
            return $this->reject(
                $request,
                'user',
                null,
                'role_not_found',
                'One or more roles do not exist.',
                422,
                ['missing_role_ids' => $missing],
                $key
            );
        }

        return $ids;
    }

    protected function superAdminCount(): int
    {
        return User::query()
            ->where(function ($query): void {
                $query->where('super_user', true)
                    ->orWhere('permissions', 'like', '%"superuser"%');
            })
            ->count();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(User $user): array
    {
        return [
            'id' => (int) $user->getKey(),
            'username' => $user->username,
            'email' => $user->email,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'phone' => $user->phone,
            'super_user' => (bool) $user->super_user,
            'is_super_user' => $user->isSuperUser(),
            'roles' => $user->relationLoaded('roles')
                ? $user->roles->map(fn (Role $role): array => ['id' => (int) $role->getKey(), 'name' => $role->name, 'slug' => $role->slug])->all()
                : [],
            'permissions' => (function () use ($user): array {
                $raw = DB::table('users')->where('id', $user->getKey())->value('permissions');

                return is_string($raw) ? (json_decode($raw, true) ?: []) : (array) ($raw ?? []);
            })(),
            'last_login' => $user->last_login?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
