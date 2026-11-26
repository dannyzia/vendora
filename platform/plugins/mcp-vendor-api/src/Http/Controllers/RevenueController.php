<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Models\Revenue;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Http\Resources\RevenueResource;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class RevenueController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request)
    {
        $vendor = VendorContext::vendor($request);

        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'type' => ['nullable', 'string', 'max:60'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Revenue::query()
            ->where('customer_id', $vendor->getKey());

        if (! empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        if (! empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        $revenues = $query
            ->with(['order' => fn ($order) => $order->select(['id', 'code'])])
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return RevenueResource::collection($revenues)->additional([
            'totals' => [
                'amount' => (float) (clone $query)->sum('amount'),
                'sub_amount' => (float) (clone $query)->sum('sub_amount'),
                'fee' => (float) (clone $query)->sum('fee'),
            ],
        ]);
    }
}
