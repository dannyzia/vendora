<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Ecommerce\Models\Discount;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpVendorApi\Support\SerializesValues;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

/**
 * Vendor coupons (ec_discounts rows owned by the store). The shape mirrors the vendor
 * dashboard: a coupon is either a fixed amount or a percentage, and it never stacks
 * with promotions.
 */
class CouponController extends Controller
{
    use HandlesVendorWrite;
    use ResolvesPagination;
    use SerializesValues;

    /**
     * @var array<int, string>
     */
    protected const TYPE_OPTIONS = ['amount', 'percentage'];

    public function index(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Discount::query()->where('store_id', $store->getKey());

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($builder) use ($search): void {
                $builder->where('code', 'like', '%'.$search.'%')
                    ->orWhere('title', 'like', '%'.$search.'%');
            });
        }

        if (array_key_exists('active', $validated) && (bool) $validated['active']) {
            $query->active()->available();
        }

        $coupons = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return $this->dataResponse([
            'data' => $coupons->getCollection()
                ->map(fn (Discount $coupon): array => $this->serialize($coupon))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $coupons->currentPage(),
                'last_page' => $coupons->lastPage(),
                'per_page' => $coupons->perPage(),
                'total' => $coupons->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:ec_discounts,code'],
            'title' => ['nullable', 'string', 'max:120'],
            'value' => ['required', 'numeric', 'min:0'],
            'type_option' => ['required', 'string', 'in:'.implode(',', self::TYPE_OPTIONS)],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['type_option'] === 'percentage' && (float) $validated['value'] > 100) {
            return $this->errorResponse(
                'invalid_coupon_value',
                'A percentage coupon cannot exceed 100.',
                422,
                ['field' => 'value']
            );
        }

        $coupon = new Discount;
        $coupon->fill($validated);
        $coupon->store_id = $store->getKey();
        $coupon->type = 'coupon';
        $coupon->target = 'all-orders';
        $coupon->can_use_with_promotion = false;
        $coupon->display_at_checkout = false;
        $coupon->save();

        event(new CreatedContentEvent(DISCOUNT_MODULE_SCREEN_NAME, $request, $coupon));

        return $this->dataResponse($this->serialize($coupon->refresh()), 201);
    }

    /**
     * Mirror of Botble\Marketplace\Http\Controllers\Fronts\DiscountController@postGenerateCoupon:
     * a twelve-character uppercase code that no coupon on the platform uses yet.
     *
     * The panel's create form asks for this code before the coupon exists; nothing
     * is written here, so the endpoint is a generator rather than a write. The
     * uniqueness check is deliberately platform-wide, exactly like the panel: two
     * stores may not share a coupon code, because the checkout lookup is by code.
     */
    public function generateCode(): JsonResponse
    {
        do {
            $code = strtoupper(Str::random(12));
        } while (Discount::query()->where('code', $code)->exists());

        return $this->dataResponse($code);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $store = VendorContext::store($request);

        $coupon = Discount::query()
            ->where('store_id', $store->getKey())
            ->find($id);

        if (! $coupon) {
            return $this->errorResponse('coupon_not_found', sprintf('No coupon with id %d in your store.', $id), 404);
        }

        if (! $request->boolean('confirm_delete', false)) {
            return $this->errorResponse(
                'delete_confirmation_required',
                'Deleting a coupon is permanent. Resend with confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id]
            );
        }

        $coupon->delete();

        return $this->dataResponse(['id' => $id, 'deleted' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serialize(Discount $coupon): array
    {
        return [
            'id' => (int) $coupon->getKey(),
            'code' => $coupon->code,
            'title' => $coupon->title,
            'value' => $coupon->value !== null ? (float) $coupon->value : null,
            'type_option' => $coupon->type_option,
            'quantity' => $coupon->quantity !== null ? (int) $coupon->quantity : null,
            'total_used' => (int) $coupon->total_used,
            'description' => $coupon->description,
            'start_date' => $this->dateValue($coupon->start_date),
            'end_date' => $this->dateValue($coupon->end_date),
            'is_expired' => $coupon->isExpired(),
        ];
    }
}
