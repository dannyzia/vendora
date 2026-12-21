<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\ACL\Models\User;
use Botble\Base\Models\AdminNotification;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The admin notification inbox (bell icon) as data.
 *
 * The panel renders an HTML partial; these endpoints return the same rows. The
 * panel has no permission flag for this screen — every admin sees the
 * notifications their own permissions allow — so the visibility filter is
 * applied row by row here, exactly as AdminNotificationQueryBuilder does.
 */
class NotificationController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'unread_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $this->visibleQuery($request);

        if ($request->boolean('unread_only', false)) {
            $query->whereNull('read_at');
        }

        $notifications = $query
            ->latest()
            ->paginate($this->perPage($request))
            ->through(fn (AdminNotification $notification): array => $this->snapshot($notification));

        return response()->json([
            'data' => $notifications->items(),
            'unread_count' => $this->unreadCount($request),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
            ],
        ]);
    }

    public function countUnread(Request $request): JsonResponse
    {
        return response()->json(['data' => ['unread_count' => $this->unreadCount($request)]]);
    }

    public function read(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        $key = $this->idempotencyKeyOrFail($request, 'notification', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $notification = $this->findVisible($request, $id);

        if (! $notification instanceof AdminNotification) {
            return $this->reject($request, 'notification', $id, 'notification_not_found', sprintf('No notification with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($notification);

        if ($notification->read_at === null) {
            $notification->markAsRead();
            $notification->refresh();
        }

        $this->auditSuccess($request, 'notification', $id, $key, false, $before, $this->snapshot($notification));

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $this->snapshot($notification),
            'data' => $this->snapshot($notification),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function readAll(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'notification');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $updated = $this->visibleQuery($request)
            ->whereNull('read_at')
            ->update(['read_at' => Carbon::now()]);

        $this->auditSuccess($request, 'notification', null, $key, false, ['unread' => $updated], ['unread' => 0]);

        $payload = [
            'dry_run' => false,
            'data' => ['marked_read' => $updated, 'unread_count' => 0],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        $key = $this->idempotencyKeyOrFail($request, 'notification', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $notification = $this->findVisible($request, $id);

        if (! $notification instanceof AdminNotification) {
            return $this->reject($request, 'notification', $id, 'notification_not_found', sprintf('No notification with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($notification);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'notification',
                $id,
                'delete_confirmation_required',
                'Deleting a notification is permanent. Re-run with dry_run=false and confirm_delete=true after a human approved it.',
                422,
                [],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'notification', $id, $key, true, $before, []);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => null, 'data' => ['deleted' => false, 'id' => $id]]);
        }

        $notification->delete();

        $this->auditSuccess($request, 'notification', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['deleted' => true, 'id' => $id],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroyAll(Request $request): JsonResponse
    {
        $key = $this->idempotencyKeyOrFail($request, 'notification');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $total = $this->visibleQuery($request)->count();
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'notification',
                null,
                'delete_confirmation_required',
                'Deleting every notification is permanent. Re-run with dry_run=false and confirm_delete=true after a human approved it.',
                422,
                ['notifications' => $total],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'notification', null, $key, true, ['notifications' => $total], []);

            return response()->json(['dry_run' => true, 'before' => ['notifications' => $total], 'after' => null, 'data' => ['deleted' => 0, 'would_delete' => $total]]);
        }

        $deleted = $this->visibleQuery($request)->delete();

        $this->auditSuccess($request, 'notification', null, $key, false, ['notifications' => $total], []);

        $payload = [
            'dry_run' => false,
            'before' => ['notifications' => $total],
            'after' => null,
            'data' => ['deleted' => $deleted],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The rows this admin may see, mirroring AdminNotificationQueryBuilder::hasPermission().
     */
    protected function visibleQuery(Request $request): Builder
    {
        $query = AdminNotification::query();
        $user = $request->user();

        if ($user instanceof User && ! $user->isSuperUser()) {
            $permissions = array_keys(array_filter((array) ($user->permissions ?? [])));

            $query->where(function (Builder $builder) use ($permissions): void {
                $builder->whereNull('permission');

                if ($permissions !== []) {
                    $builder->orWhereIn('permission', $permissions);
                }
            });
        }

        return $query;
    }

    protected function findVisible(Request $request, int $id): ?AdminNotification
    {
        $notification = $this->visibleQuery($request)->find($id);

        return $notification instanceof AdminNotification ? $notification : null;
    }

    protected function unreadCount(Request $request): int
    {
        return $this->visibleQuery($request)->whereNull('read_at')->count();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(AdminNotification $notification): array
    {
        return [
            'id' => (int) $notification->getKey(),
            'title' => $notification->title,
            'description' => $notification->description,
            'action_label' => $notification->action_label,
            'action_url' => $notification->action_url,
            'permission' => $notification->permission,
            'read_at' => $notification->read_at?->toIso8601String(),
            'is_read' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
