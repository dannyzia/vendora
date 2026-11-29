<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Models\Message;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Support\SerializesValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Customer messages sent to this store. A vendor may read and delete its own
 * messages; nothing here can be sent back, because the dashboard has no reply action
 * either (the vendor answers by email).
 */
class MessageController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;
    use SerializesValues;

    public function index(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Message::query()->where('store_id', $store->getKey());

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('content', 'like', '%'.$search.'%');
            });
        }

        $messages = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return $this->dataResponse([
            'data' => $messages->getCollection()
                ->map(fn (Message $message): array => $this->serialize($message, false))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'per_page' => $messages->perPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);

        $message = Message::query()
            ->where('store_id', $store->getKey())
            ->find($id);

        if (! $message) {
            return $this->errorResponse('message_not_found', sprintf('No message with id %d in your store.', $id), 404);
        }

        return $this->dataResponse($this->serialize($message, true));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);

        $message = Message::query()
            ->where('store_id', $store->getKey())
            ->find($id);

        if (! $message) {
            return $this->errorResponse('message_not_found', sprintf('No message with id %d in your store.', $id), 404);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting a message is permanent. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id]
            );
        }

        $message->delete();

        return $this->dataResponse(['id' => $id, 'deleted' => true]);
    }

    /**
     * In a list the body is shortened so a page of messages stays small; the single
     * message view returns it in full.
     *
     * @return array<string, mixed>
     */
    protected function serialize(Message $message, bool $full): array
    {
        $content = (string) $message->content;

        return [
            'id' => (int) $message->getKey(),
            'name' => $message->name,
            'email' => $message->email,
            'content' => $full ? $content : mb_strimwidth($content, 0, 160, '…'),
            'created_at' => $this->dateValue($message->created_at),
        ];
    }
}
