<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Base\Models\BaseModel;
use Botble\Rfq\Models\Rfq;
use Botble\Rfq\Models\RfqQuote;
use FriendsOfBotble\RequestQuote\Enums\RequestQuoteStatusEnum;
use FriendsOfBotble\RequestQuote\Models\RequestQuote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Request quotes and the RFQ plugin (D9).
 *
 * The panel shows both as tables with a detail page and inline edits; here they
 * are list, show and the two writes the detail page offers (notes and status).
 */
class RequestQuoteAdminController extends PanelController
{
    protected const PERMISSION = 'request-quote.index';

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'request_quote')) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:60'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        ['page' => $page, 'per_page' => $perPage] = $this->pagination($request);

        $query = RequestQuote::query()->with('product:id,name');

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['search'])) {
            $needle = $validated['search'];
            $query->where(function ($builder) use ($needle): void {
                $builder->where('name', 'like', '%'.$needle.'%')
                    ->orWhere('email', 'like', '%'.$needle.'%')
                    ->orWhere('company', 'like', '%'.$needle.'%');
            });
        }

        $quotes = $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        return $this->ok([
            'data' => $quotes->getCollection()->map(static fn (RequestQuote $quote): array => [
                'id' => (int) $quote->getKey(),
                'product_id' => $quote->product_id ? (int) $quote->product_id : null,
                'product_name' => $quote->product?->name,
                'name' => $quote->name,
                'email' => $quote->email,
                'phone' => $quote->phone,
                'company' => $quote->company,
                'quantity' => (int) $quote->quantity,
                'status' => $quote->status?->getValue() ?? $quote->status,
                'created_at' => $quote->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => [
                'current_page' => $quotes->currentPage(),
                'last_page' => $quotes->lastPage(),
                'per_page' => $quotes->perPage(),
                'total' => $quotes->total(),
            ],
        ]);
    }

    public function show(Request $request, int $quote): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'request_quote', $quote)) {
            return $denied;
        }

        $record = RequestQuote::query()->with('product:id,name')->find($quote);

        if (! $record) {
            return $this->errorResponse('request_quote_not_found', sprintf('No request quote with id %d.', $quote), 404);
        }

        return $this->ok([
            'id' => (int) $record->getKey(),
            'product' => $record->product ? ['id' => (int) $record->product->getKey(), 'name' => $record->product->name] : null,
            'name' => $record->name,
            'email' => $record->email,
            'phone' => $record->phone,
            'company' => $record->company,
            'quantity' => (int) $record->quantity,
            'message' => $record->message,
            'status' => $record->status?->getValue() ?? $record->status,
            'admin_notes' => $record->admin_notes,
            'created_at' => $record->created_at?->toIso8601String(),
        ]);
    }

    public function destroy(Request $request, int $quote): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'request_quote', $quote)) {
            return $denied;
        }

        $request->validate(['dry_run' => ['nullable', 'boolean'], 'confirm_delete' => ['nullable', 'boolean']]);

        $key = $this->idempotencyKeyOrFail($request, 'request_quote', $quote);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $record = RequestQuote::query()->find($quote);

        if (! $record) {
            return $this->reject($request, 'request_quote', $quote, 'request_quote_not_found', sprintf('No request quote with id %d.', $quote), 404, [], $key);
        }

        $before = ['id' => (int) $record->getKey(), 'email' => $record->email];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'request_quote', $quote, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'request_quote',
                $quote,
                'delete_confirmation_required',
                'Deleting a quote request cannot be undone. Resend with confirm_delete=true after a human approved it.',
                422,
                ['required_field' => 'confirm_delete'],
                $key
            );
        }

        $record->delete();

        $this->auditSuccess($request, 'request_quote', $quote, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => null, 'data' => ['id' => $quote, 'deleted' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateNotes(Request $request, int $quote): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'request_quote', $quote)) {
            return $denied;
        }

        $validated = $request->validate([
            'admin_notes' => ['present', 'nullable', 'string', 'max:5000'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'request_quote', $quote);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $record = RequestQuote::query()->find($quote);

        if (! $record) {
            return $this->reject($request, 'request_quote', $quote, 'request_quote_not_found', sprintf('No request quote with id %d.', $quote), 404, [], $key);
        }

        $before = ['admin_notes' => $record->admin_notes];
        $after = ['admin_notes' => $validated['admin_notes']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'request_quote', $quote, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $record->admin_notes = $validated['admin_notes'];
        $record->save();

        $this->auditSuccess($request, 'request_quote', $quote, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateStatus(Request $request, int $quote): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'request_quote', $quote)) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'max:60'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'request_quote', $quote);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $allowed = array_values(array_map(static fn ($case): string => (string) $case, RequestQuoteStatusEnum::values()));

        if (! in_array($validated['status'], $allowed, true)) {
            return $this->reject(
                $request,
                'request_quote',
                $quote,
                'invalid_request_quote_status',
                'The status must be one of: '.implode(', ', $allowed).'.',
                422,
                ['allowed' => $allowed],
                $key
            );
        }

        $record = RequestQuote::query()->find($quote);

        if (! $record) {
            return $this->reject($request, 'request_quote', $quote, 'request_quote_not_found', sprintf('No request quote with id %d.', $quote), 404, [], $key);
        }

        $before = ['status' => $record->status?->getValue() ?? $record->status];
        $after = ['status' => $validated['status']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'request_quote', $quote, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $record->status = $validated['status'];
        $record->save();

        $this->auditSuccess($request, 'request_quote', $quote, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $after];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * GET /rfq — the RFQ admin listing (the panel page itself renders no data).
     */
    public function rfqIndex(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'rfq.index', 'rfq')) {
            return $denied;
        }

        ['page' => $page, 'per_page' => $perPage] = $this->pagination($request);

        $rfqs = Rfq::query()->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        return $this->ok([
            'data' => $rfqs->getCollection()->map(static fn (BaseModel $rfq): array => [
                'id' => (int) $rfq->getKey(),
                'reference_number' => $rfq->reference_number,
                'title' => $rfq->title,
                'status' => $rfq->status?->value ?? $rfq->status,
                'quantity' => $rfq->quantity,
                'currency' => $rfq->currency,
                'quote_count' => (int) $rfq->quote_count,
                'published_at' => $rfq->published_at?->toIso8601String(),
                'created_at' => $rfq->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => [
                'current_page' => $rfqs->currentPage(),
                'last_page' => $rfqs->lastPage(),
                'per_page' => $rfqs->perPage(),
                'total' => $rfqs->total(),
            ],
        ]);
    }

    /**
     * GET /rfq/quotes
     */
    public function rfqQuotes(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'rfq.index', 'rfq_quote')) {
            return $denied;
        }

        $validated = $request->validate([
            'rfq_id' => ['nullable', 'integer', 'min:1'],
            'store_id' => ['nullable', 'integer', 'min:1'],
        ]);

        ['page' => $page, 'per_page' => $perPage] = $this->pagination($request);

        $query = RfqQuote::query()->with('rfq:id,reference_number,title');

        if (! empty($validated['rfq_id'])) {
            $query->where('rfq_id', $validated['rfq_id']);
        }

        if (! empty($validated['store_id'])) {
            $query->where('store_id', $validated['store_id']);
        }

        $quotes = $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        return $this->ok([
            'data' => $quotes->getCollection()->map(static fn (BaseModel $quote): array => [
                'id' => (int) $quote->getKey(),
                'rfq_id' => (int) $quote->rfq_id,
                'rfq_reference' => $quote->rfq?->reference_number,
                'store_id' => $quote->store_id ? (int) $quote->store_id : null,
                'unit_price' => (float) $quote->unit_price,
                'total_price' => (float) $quote->total_price,
                'currency' => $quote->currency,
                'lead_time_days' => $quote->lead_time_days !== null ? (int) $quote->lead_time_days : null,
                'status' => $quote->status?->value ?? $quote->status,
                'created_at' => $quote->created_at?->toIso8601String(),
            ])->all(),
            'pagination' => [
                'current_page' => $quotes->currentPage(),
                'last_page' => $quotes->lastPage(),
                'per_page' => $quotes->perPage(),
                'total' => $quotes->total(),
            ],
        ]);
    }
}
