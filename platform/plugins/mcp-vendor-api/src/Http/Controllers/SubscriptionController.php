<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\Http\Resources\SubscriptionResource;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SubscriptionController extends Controller
{
    public function index(Request $request)
    {
        $vendor = VendorContext::vendor($request);

        $subscriptions = VendorSubscription::query()
            ->with('plan')
            ->where('customer_id', $vendor->getKey())
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $current = $subscriptions->first(
            fn (VendorSubscription $subscription): bool => $subscription->isActive()
        ) ?? $subscriptions->first();

        return response()->json([
            'data' => [
                'current' => $current ? (new SubscriptionResource($current))->resolve($request) : null,
                'history' => SubscriptionResource::collection($subscriptions)->resolve($request),
            ],
        ]);
    }
}
