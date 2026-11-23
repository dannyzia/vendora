<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Marketplace\Enums\StoreStatusEnum;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\VendorInfo;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Resources\StoreResource;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class StoreController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(StoreStatusEnum::class))],
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Store::query()
            ->select(['id', 'name', 'email', 'phone', 'status', 'customer_id', 'created_at'])
            ->with(['customer' => fn ($customer) => $customer->select(['id', 'name', 'email'])]);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['search'])) {
            $search = $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder
                    ->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            });
        }

        $stores = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        $vendorInfos = VendorInfo::query()
            ->select(['id', 'customer_id', 'balance', 'total_fee', 'total_revenue'])
            ->whereIn('customer_id', $stores->pluck('customer_id')->filter()->all())
            ->get()
            ->keyBy('customer_id');

        foreach ($stores as $store) {
            $store->setAttribute('vendor_info', $vendorInfos->get($store->customer_id));
        }

        return StoreResource::collection($stores);
    }
}
