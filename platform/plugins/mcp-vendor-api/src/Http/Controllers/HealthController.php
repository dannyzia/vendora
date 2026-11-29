<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Product;
use Botble\McpVendorApi\Http\Resources\HealthResource;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Laravel\Sanctum\PersonalAccessToken;

class HealthController extends Controller
{
    public function index(Request $request): HealthResource
    {
        $vendor = VendorContext::vendor($request);
        $store = VendorContext::store($request);
        $token = $request->user()?->currentAccessToken();

        // `abilities` is a cast attribute on Sanctum's PersonalAccessToken, not a
        // method, so it must be read with the same type check as the ability
        // middleware. Anything else (a TransientToken, no token) carries no scopes.
        $isPersonalToken = $token instanceof PersonalAccessToken;

        $abilities = $isPersonalToken
            ? array_values(array_unique(array_filter(array_map('strval', (array) $token->abilities))))
            : [];

        $tokenCan = static fn (string $ability): bool => $isPersonalToken
            && in_array($ability, $abilities, true);

        $capabilities = [];

        foreach ((array) config('plugins.mcp-vendor-api.general.abilities', []) as $key => $ability) {
            $capabilities[(string) $key] = $tokenCan((string) $ability);
        }

        return new HealthResource([
            'vendor' => [
                'id' => (int) $vendor->getKey(),
                'name' => (string) $vendor->name,
                'email' => $vendor->email,
                'is_verified' => (bool) $vendor->is_verified,
            ],
            'store' => [
                'id' => (int) $store->getKey(),
                'name' => (string) $store->name,
                'status' => $store->status?->getValue(),
                'vacation_mode' => (bool) $store->vacation_mode,
            ],
            'token' => [
                'id' => $isPersonalToken ? $token->getKey() : null,
                'name' => $isPersonalToken ? $token->name : null,
                'abilities' => $abilities,
                'expires_at' => $isPersonalToken ? $token->expires_at?->toIso8601String() : null,
                'never_expires' => ! $isPersonalToken || $token->expires_at === null,
            ],
            'capabilities' => $capabilities,
            'counts' => [
                'products' => Product::query()
                    ->where('store_id', $store->getKey())
                    ->where('is_variation', false)
                    ->count(),
                'pending_orders' => Order::query()
                    ->where('store_id', $store->getKey())
                    ->where('status', 'pending')
                    ->count(),
            ],
            'rate_limits' => [
                'read_per_minute' => (int) config('plugins.mcp-vendor-api.general.rate_limits.read_per_minute', 60),
                'write_per_minute' => (int) config('plugins.mcp-vendor-api.general.rate_limits.write_per_minute', 15),
            ],
        ]);
    }
}
