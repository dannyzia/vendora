<?php

namespace Botble\McpAdminApi\Http\Controllers\System;

use Botble\ACL\Models\User;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

/**
 * Sanctum token lifecycle for admin users.
 *
 * The plaintext token is returned exactly once, in the live mint response, and is
 * never written to the audit log; the stored hash is never serialized at all.
 */
class TokenController extends Controller
{
    use HandlesSystemWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.edit', 'token')) {
            return $denied;
        }

        $query = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->orderByDesc('id');

        if ($request->filled('admin_user_id')) {
            $query->where('tokenable_id', (int) $request->query('admin_user_id'));
        }

        $tokens = $query->limit(200)->get();

        $emails = User::query()
            ->whereIn('id', $tokens->pluck('tokenable_id')->unique())
            ->pluck('email', 'id');

        $rows = $tokens->map(fn (PersonalAccessToken $token): array => [
            'id' => (int) $token->getKey(),
            'admin_user_id' => (int) $token->tokenable_id,
            'admin_email' => $emails[$token->tokenable_id] ?? null,
            'name' => $token->name,
            'abilities' => $token->abilities ?? [],
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'expires_at' => $token->expires_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
            'is_current' => (int) $request->user()->currentAccessToken()?->getKey() === (int) $token->getKey(),
        ])->all();

        return response()->json([
            'count' => count($rows),
            'tokens' => $rows,
            'allowed_abilities' => $this->allowedAbilities(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.edit', 'token')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'token');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $target = $this->targetUser($request);

        if ($target instanceof JsonResponse) {
            return $target;
        }

        $name = (string) $request->input('name', 'admin-mcp');

        if (trim($name) === '') {
            return $this->reject($request, 'token', null, 'name_required', 'A token name is required.', 422, [], $key);
        }

        $abilities = $request->input('abilities', ['mcp:read']);

        if (! is_array($abilities) || $abilities === []) {
            return $this->reject($request, 'token', null, 'abilities_required', 'Provide at least one ability.', 422, ['allowed_abilities' => $this->allowedAbilities()], $key);
        }

        $abilities = array_values(array_unique(array_map('strval', $abilities)));
        $unknown = array_values(array_diff($abilities, $this->allowedAbilities()));

        if ($unknown !== []) {
            return $this->reject(
                $request,
                'token',
                null,
                'unknown_abilities',
                'Unknown abilities: '.implode(', ', $unknown).'.',
                422,
                ['allowed_abilities' => $this->allowedAbilities()],
                $key
            );
        }

        $days = $request->input('days', 30);
        $days = $days === null ? null : (int) $days;

        if ($days !== null && ($days < 1 || $days > 3650)) {
            return $this->reject($request, 'token', null, 'invalid_days', 'days must be between 1 and 3650, or null for no expiry.', 422, [], $key);
        }

        $allowSuperAdmin = $request->boolean('allow_super_admin', false);

        if ($target->isSuperUser() && ! $allowSuperAdmin) {
            return $this->reject(
                $request,
                'token',
                null,
                'super_admin_token_forbidden',
                'Minting a token for a super admin needs allow_super_admin=true and a human decision.',
                403,
                ['admin_user_id' => (int) $target->getKey()],
                $key
            );
        }

        $plan = [
            'admin_user_id' => (int) $target->getKey(),
            'admin_email' => $target->email,
            'name' => $name,
            'abilities' => $abilities,
            'days' => $days,
            'expires_at' => $days ? now()->addDays($days)->toIso8601String() : null,
            'token' => '[RETURNED ONCE]',
        ];

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'token', null, $key, true, [], $plan);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $plan,
                'data' => $plan,
                'warning' => 'A live mint returns the plaintext token exactly once; store it in the MCP client secret store, never in chat.',
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'token', null, $key)) {
            return $gate;
        }

        try {
            $newToken = $target->createToken($name, $abilities, $days ? now()->addDays($days) : null);
        } catch (Throwable $exception) {
            return $this->reject($request, 'token', null, 'token_mint_failed', 'The token could not be created: '.$exception->getMessage(), 500, [], $key);
        }

        $result = array_merge($plan, [
            'token' => $newToken->plainTextToken,
            'token_id' => (int) $newToken->accessToken->getKey(),
        ]);

        $this->auditSuccess($request, 'token', (int) $newToken->accessToken->getKey(), $key, false, [], array_merge($plan, ['token' => '[NOT LOGGED]']));

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => array_merge($plan, ['token' => '[NOT LOGGED]']),
            'data' => $result,
            'warning' => 'This plaintext token is shown once and cannot be retrieved again.',
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'users.edit', 'token', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'token', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $token = PersonalAccessToken::query()
            ->where('tokenable_type', User::class)
            ->find($id);

        if (! $token) {
            return $this->reject($request, 'token', $id, 'token_not_found', sprintf('No admin token with id %d.', $id), 404, [], $key);
        }

        $current = $request->user()->currentAccessToken();

        if ($current instanceof PersonalAccessToken && (int) $current->getKey() === $id) {
            return $this->reject(
                $request,
                'token',
                $id,
                'self_token_protected',
                'The authenticated token cannot revoke itself: the caller would lose access mid-request.',
                409,
                [],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun) {
            if ($gate = $this->systemConfirmationOrFail($request, 'token', $id, $key, 'confirm_delete')) {
                return $gate;
            }
        }

        $before = [
            'id' => (int) $token->getKey(),
            'admin_user_id' => (int) $token->tokenable_id,
            'name' => $token->name,
            'abilities' => $token->abilities ?? [],
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'token', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => ['revoked' => false, 'id' => $id],
            ]);
        }

        $token->delete();

        $this->auditSuccess($request, 'token', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['revoked' => true, 'id' => $id],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function targetUser(Request $request): User|JsonResponse
    {
        $userId = $request->input('user_id');
        $email = $request->input('email');

        if ($userId !== null) {
            $user = User::query()->find((int) $userId);
        } elseif (is_string($email) && $email !== '') {
            $user = User::query()->where('email', $email)->first();
        } else {
            return $this->errorResponse('target_required', 'Provide user_id or email for the token owner.', 422);
        }

        if (! $user instanceof User) {
            return $this->errorResponse('user_not_found', 'No admin user matches that user_id or email.', 404);
        }

        return $user;
    }

    /**
     * @return string[]
     */
    protected function allowedAbilities(): array
    {
        $abilities = (array) config('plugins.mcp-admin-api.general.abilities', []);

        return array_values(array_unique(array_filter([
            $abilities['read'] ?? 'mcp:read',
            $abilities['write'] ?? 'mcp:write',
            $abilities['delete'] ?? 'mcp:delete',
            $abilities['system'] ?? 'mcp:system',
        ])));
    }
}
