<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\Review;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Support\EnumValues;
use Botble\McpVendorApi\Support\SerializesValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Reviews of this store's products. Read-only: approving or replying to a review is
 * an administrator action in Botble, so a vendor token cannot change one.
 *
 * The customer email is never returned; the name and comment are what the vendor
 * needs to answer a complaint.
 */
class ReviewController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;
    use SerializesValues;

    public function index(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(BaseStatusEnum::class))],
            'star' => ['nullable', 'integer', 'min:1', 'max:5'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $productIds = Product::query()
            ->where('store_id', $store->getKey())
            ->where('is_variation', false)
            ->pluck('id');

        $query = Review::query()
            ->whereIn('product_id', $productIds)
            ->with('product');

        if (! empty($validated['product_id'])) {
            $query->where('product_id', (int) $validated['product_id']);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['star'])) {
            $query->where('star', (int) $validated['star']);
        }

        $reviews = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return $this->dataResponse([
            'data' => $reviews->getCollection()
                ->map(fn (Review $review): array => [
                    'id' => (int) $review->getKey(),
                    'product_id' => (int) $review->product_id,
                    'product_name' => $review->product?->name,
                    'customer_name' => $review->customer_name ?: $review->userName,
                    'star' => (int) $review->star,
                    'comment' => $review->comment,
                    'status' => $this->enumValue($review->status),
                    'created_at' => $this->dateValue($review->created_at),
                ])
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'per_page' => $reviews->perPage(),
                'total' => $reviews->total(),
            ],
        ]);
    }
}
