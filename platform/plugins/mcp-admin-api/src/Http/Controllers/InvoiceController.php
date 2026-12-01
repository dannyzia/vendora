<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\DeletedContentEvent;
use Botble\Ecommerce\Models\Invoice;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Supports\InvoiceHelper;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Requests\GenerateInvoicesRequest;
use Botble\McpAdminApi\Http\Resources\InvoiceResource;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Invoice list, detail, bulk generation and delete.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\InvoiceController (index, edit view,
 * destroy, generateInvoices). The panel's invoice PDF is streamed to the browser
 * through InvoiceHelper::downloadInvoice(); a JSON API cannot stream a file back
 * into an MCP client, so that action stays in the admin panel and is not exposed
 * here. Invoice rows themselves are immutable apart from delete: the panel has no
 * update route either.
 */
class InvoiceController extends Controller
{
    use HandlesAdminWrite;
    use ResolvesPagination;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected InvoiceHelper $invoices,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice.index', 'invoice')) {
            return $denied;
        }

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:60'],
            'payment_id' => ['nullable', 'integer', 'min:1'],
            'reference_id' => ['nullable', 'integer', 'min:1'],
            'reference_type' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $query = Invoice::query()
            ->with('payment')
            ->withCount('items');

        if (! empty($validated['search'])) {
            $search = $validated['search'];

            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('code', 'like', '%'.$search.'%')
                    ->orWhere('customer_name', 'like', '%'.$search.'%')
                    ->orWhere('customer_email', 'like', '%'.$search.'%');
            });
        }

        foreach (['status', 'payment_id', 'reference_id', 'reference_type'] as $filter) {
            if (isset($validated[$filter])) {
                $query->where($filter, $validated[$filter]);
            }
        }

        if (! empty($validated['date_from'])) {
            $query->whereDate('created_at', '>=', $validated['date_from']);
        }

        if (! empty($validated['date_to'])) {
            $query->whereDate('created_at', '<=', $validated['date_to']);
        }

        $invoices = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return InvoiceResource::collection($invoices)->response();
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice.index', 'invoice', $id)) {
            return $denied;
        }

        $invoice = Invoice::query()
            ->with(['items', 'payment'])
            ->find($id);

        if (! $invoice) {
            return $this->errorResponse('invoice_not_found', sprintf('No invoice with id %d.', $id), 404);
        }

        return response()->json([
            'data' => (new InvoiceResource($invoice))->resolve(),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice.destroy', 'invoice', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'invoice', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'invoice',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $invoice = Invoice::query()->find($id);

        if (! $invoice) {
            return $this->reject($request, 'invoice', $id, 'invoice_not_found', sprintf('No invoice with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($invoice);

        if ($dryRun) {
            $this->auditSuccess($request, 'invoice', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        try {
            DB::transaction(function () use ($invoice, $request): void {
                $invoice->delete();

                DeletedContentEvent::dispatch(Invoice::class, $request, $invoice);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'invoice',
                $id,
                'invoice_delete_failed',
                'The invoice could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'invoice', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Mirror of InvoiceController::generateInvoices: every finished order without an
     * invoice gets one, built by the panel's own InvoiceHelper::store(). The panel
     * returns a flash message; this returns the count and the new invoice codes.
     */
    public function generate(GenerateInvoicesRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice.edit', 'invoice')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'invoice');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);

        /** @var array<int, int> $orderIds */
        $orderIds = Order::query()
            ->where('is_finished', true)
            ->doesntHave('invoice')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($dryRun) {
            $this->auditSuccess($request, 'invoice', null, $key, true, [], ['order_ids' => $orderIds]);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => ['order_ids' => $orderIds, 'would_generate' => count($orderIds)],
                'data' => ['would_generate' => count($orderIds), 'order_ids' => $orderIds],
            ]);
        }

        if ($orderIds === []) {
            $payload = [
                'dry_run' => false,
                'before' => null,
                'after' => ['generated' => 0, 'invoice_codes' => []],
                'data' => ['generated' => 0, 'invoice_codes' => []],
                'message' => 'Every finished order already has an invoice.',
            ];

            $this->auditSuccess($request, 'invoice', null, $key, false, [], ['generated' => 0]);
            $this->idempotency->put($request, $key, 200, $payload);

            return response()->json($payload);
        }

        try {
            /** @var array<int, string> $codes */
            $codes = DB::transaction(function () use ($orderIds): array {
                $codes = [];

                foreach (Order::query()->whereIn('id', $orderIds)->orderBy('id')->get() as $order) {
                    /** @var Invoice $invoice */
                    $invoice = $this->invoices->store($order);
                    $codes[] = (string) $invoice->code;
                }

                return $codes;
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'invoice',
                null,
                'invoice_generation_failed',
                'The invoices could not be generated: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'invoice', null, $key, false, [], ['invoice_codes' => $codes]);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => ['generated' => count($codes), 'invoice_codes' => $codes],
            'data' => ['generated' => count($codes), 'invoice_codes' => $codes],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Invoice $invoice): array
    {
        return [
            'id' => (int) $invoice->getKey(),
            'code' => $invoice->code,
            'status' => $invoice->status?->getValue(),
            'amount' => $invoice->amount !== null ? (float) $invoice->amount : null,
            'customer_name' => $invoice->customer_name,
            'customer_email' => $invoice->customer_email,
            'reference_id' => $invoice->reference_id !== null ? (int) $invoice->reference_id : null,
            'payment_id' => $invoice->payment_id !== null ? (int) $invoice->payment_id : null,
        ];
    }
}
