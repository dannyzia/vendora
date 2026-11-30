<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Enums\SubscriptionInvoiceStatusEnum;
use Botble\Marketplace\Models\VendorSubscriptionInvoice;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Resources\SubscriptionInvoiceResource;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * The vendor's subscription billing history, as data.
 *
 * The dashboard serves the same rows as a PDF. An MCP client cannot receive a file, so
 * the invoice is returned as a JSON record — code, amounts, tax, status and the billing
 * block that was snapshotted when the charge happened. Every query is filtered by the
 * authenticated customer id, so another vendor's invoice is a 404 and never a hint that
 * it exists.
 */
class SubscriptionInvoiceController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;

    public function index(Request $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(SubscriptionInvoiceStatusEnum::class))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = VendorSubscriptionInvoice::query()->forCustomer($vendor->getKey());

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['from'])) {
            $query->where('created_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->where('created_at', '<=', $validated['to']);
        }

        $invoices = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return $this->dataResponse([
            'data' => SubscriptionInvoiceResource::collection($invoices)->resolve($request),
            'meta' => [
                'current_page' => $invoices->currentPage(),
                'last_page' => $invoices->lastPage(),
                'per_page' => $invoices->perPage(),
                'total' => $invoices->total(),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $vendor = VendorContext::vendor($request);

        $invoice = VendorSubscriptionInvoice::query()
            ->forCustomer($vendor->getKey())
            ->find($id);

        if (! $invoice) {
            return $this->errorResponse('invoice_not_found', sprintf('No subscription invoice with id %d for your account.', $id), 404);
        }

        return $this->dataResponse((new SubscriptionInvoiceResource($invoice))->resolve($request));
    }
}
