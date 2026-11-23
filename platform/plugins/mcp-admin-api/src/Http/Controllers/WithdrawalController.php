<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Marketplace\Enums\WithdrawalStatusEnum;
use Botble\Marketplace\Models\Withdrawal;
use Botble\McpAdminApi\Http\Controllers\Concerns\ResolvesPagination;
use Botble\McpAdminApi\Http\Resources\WithdrawalResource;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class WithdrawalController extends Controller
{
    use ResolvesPagination;

    public function index(Request $request)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(EnumValues::of(WithdrawalStatusEnum::class))],
            'customer_id' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Withdrawal::query()
            ->select([
                'id',
                'customer_id',
                'fee',
                'amount',
                'current_balance',
                'currency',
                'description',
                'payment_channel',
                'status',
                'transaction_id',
                'created_at',
                'updated_at',
            ])
            ->with(['customer' => fn ($customer) => $customer->select(['id', 'name', 'email'])]);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['customer_id'])) {
            $query->where('customer_id', $validated['customer_id']);
        }

        $withdrawals = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return WithdrawalResource::collection($withdrawals);
    }
}
