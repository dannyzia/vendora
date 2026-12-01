<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\Marketplace\Models\Message;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * Store-to-customer messages, the marketplace inbox the panel shows.
 *
 * The panel hides the whole screen when the messaging system is switched off
 * (MarketplaceHelper::isEnabledMessagingSystem), so these endpoints answer 404 in
 * that case too. The admin can read and delete; the panel has no admin reply.
 */
class MessageController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.messages.index', 'message')) {
            return $denied;
        }

        if ($disabled = $this->messagingDisabled($request)) {
            return $disabled;
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer', 'min:1'],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Message::query()->with(['store', 'customer']);

        if (! empty($validated['store_id'])) {
            $query->where('store_id', (int) $validated['store_id']);
        }

        if (! empty($validated['customer_id'])) {
            $query->where('customer_id', (int) $validated['customer_id']);
        }

        if (! empty($validated['search'])) {
            $search = (string) $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('content', 'like', '%'.$search.'%');
            });
        }

        $messages = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->through(fn (Message $message): array => $this->snapshot($message, false));

        return response()->json([
            'data' => $messages->items(),
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    public function show(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.messages.index', 'message', $id)) {
            return $denied;
        }

        if ($disabled = $this->messagingDisabled($request)) {
            return $disabled;
        }

        $message = Message::query()->with(['store', 'customer'])->find($id);

        if (! $message instanceof Message) {
            return response()->json(['message' => sprintf('No message with id %d.', $id), 'code' => 'message_not_found'], 404);
        }

        return response()->json(['data' => $this->snapshot($message, true)]);
    }

    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.messages.destroy', 'message', $id)) {
            return $denied;
        }

        if ($disabled = $this->messagingDisabled($request)) {
            return $disabled;
        }

        $key = $this->idempotencyKeyOrFail($request, 'message', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $message = Message::query()->with(['store', 'customer'])->find($id);

        if (! $message instanceof Message) {
            return $this->reject($request, 'message', $id, 'message_not_found', sprintf('No message with id %d.', $id), 404, [], $key);
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'message',
                $id,
                'delete_confirmation_required',
                'Deleting a message is permanent. Re-run with dry_run=false and confirm_delete=true after a human approved it.',
                422,
                [],
                $key
            );
        }

        $before = $this->snapshot($message, false);

        if ($dryRun) {
            $this->auditSuccess($request, 'message', $id, $key, true, $before, []);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => null, 'data' => $before]);
        }

        try {
            $message->delete();
        } catch (Throwable $exception) {
            return $this->reject($request, 'message', $id, 'message_delete_failed', $exception->getMessage(), 500, [], $key);
        }

        $this->auditSuccess($request, 'message', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function messagingDisabled(Request $request): ?JsonResponse
    {
        if (MarketplaceHelper::isEnabledMessagingSystem()) {
            return null;
        }

        return $this->errorResponse(
            'messaging_disabled',
            'The marketplace messaging system is switched off in the marketplace settings, so there are no messages to work with.',
            404
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Message $message, bool $withContent): array
    {
        $data = [
            'id' => (int) $message->getKey(),
            'store_id' => $message->store_id !== null ? (int) $message->store_id : null,
            'store_name' => $message->store?->name !== null ? (string) $message->store->name : null,
            'customer_id' => $message->customer_id !== null ? (int) $message->customer_id : null,
            'customer_name' => $message->customer?->name !== null ? (string) $message->customer->name : null,
            'name' => $message->name,
            'email' => $message->email,
            'created_at' => (string) $message->created_at,
        ];

        if ($withContent) {
            $data['content'] = (string) $message->content;
        }

        return $data;
    }
}
