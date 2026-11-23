<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\McpAdminApi\Http\Resources\HealthResource;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Laravel\Sanctum\PersonalAccessToken;

class AdminHealthController extends Controller
{
    protected array $ecommercePermissions = [
        'ecommerce.report.index',
        'products.index',
        'ecommerce.product-inventory.index',
        'ecommerce.product-inventory.edit',
        'ecommerce.product-prices.index',
        'ecommerce.product-prices.edit',
        'orders.index',
        'customers.index',
    ];

    protected array $marketplacePermissions = [
        'marketplace.store.index',
        'marketplace.withdrawal.index',
    ];

    public function index(Request $request): HealthResource
    {
        $user = $request->user();
        $token = $user->currentAccessToken();
        $accessToken = $token instanceof PersonalAccessToken ? $token : null;

        $marketplacePermissions = is_plugin_active('marketplace') ? $this->marketplacePermissions : [];

        return new HealthResource([
            'admin' => [
                'id' => (int) $user->getKey(),
                'email' => $user->email,
                'name' => (string) $user->name,
                'is_super_user' => $user->isSuperUser(),
            ],
            'token' => [
                'id' => $accessToken?->getKey(),
                'name' => $accessToken?->name,
                'abilities' => $accessToken?->abilities ?? [],
                'expires_at' => $accessToken?->expires_at?->toIso8601String(),
            ],
            'capabilities' => [
                'system' => $accessToken?->can((string) config('plugins.mcp-admin-api.general.abilities.system', 'mcp:system')) ?? false,
                'read' => $accessToken?->can((string) config('plugins.mcp-admin-api.general.abilities.read', 'mcp:read')) ?? false,
                'write' => $accessToken?->can((string) config('plugins.mcp-admin-api.general.abilities.write', 'mcp:write')) ?? false,
                'delete' => $accessToken?->can((string) config('plugins.mcp-admin-api.general.abilities.delete', 'mcp:delete')) ?? false,
            ],
            'permissions' => [
                'ecommerce' => $this->granted($user, $this->ecommercePermissions),
                'marketplace' => $this->granted($user, $marketplacePermissions),
            ],
            'rate_limits' => [
                'read_per_minute' => (int) config('plugins.mcp-admin-api.general.rate_limits.read_per_minute', 60),
                'write_per_minute' => (int) config('plugins.mcp-admin-api.general.rate_limits.write_per_minute', 15),
            ],
        ]);
    }

    protected function granted($user, array $flags): array
    {
        return array_values(array_filter($flags, fn (string $flag): bool => $user->hasPermission($flag)));
    }
}
