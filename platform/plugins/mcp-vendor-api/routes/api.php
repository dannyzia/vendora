<?php

use Botble\McpVendorApi\Http\Controllers\HealthController;
use Botble\McpVendorApi\Http\Controllers\OrderController;
use Botble\McpVendorApi\Http\Controllers\OrderShipmentController;
use Botble\McpVendorApi\Http\Controllers\ProductController;
use Botble\McpVendorApi\Http\Controllers\ProductInventoryController;
use Botble\McpVendorApi\Http\Controllers\ProductPricingController;
use Botble\McpVendorApi\Http\Controllers\ProductVariationController;
use Botble\McpVendorApi\Http\Controllers\ProductWriteController;
use Botble\McpVendorApi\Http\Controllers\RevenueController;
use Botble\McpVendorApi\Http\Controllers\StoreController;
use Botble\McpVendorApi\Http\Controllers\SubscriptionController;
use Botble\McpVendorApi\Http\Controllers\SummaryController;
use Botble\McpVendorApi\Http\Controllers\WithdrawalController;
use Botble\McpVendorApi\Http\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;

/*
 * Every route resolves the vendor and store from the bearer token only. No route
 * accepts a store_id, vendor_id or customer_id that selects the tenant.
 */
Route::prefix('api/v1/vendor-mcp')
    ->middleware([
        ForceJsonResponse::class,
        'auth:sanctum',
        'vendor-mcp.store',
    ])
    ->as('mcp-vendor-api.')
    ->group(function (): void {
        // Health only needs a valid vendor token: it is how a client discovers
        // which scoped abilities its token actually carries. The ability middleware
        // runs with no required ability so it still refuses wildcard `*` tokens.
        Route::middleware(['vendor-mcp.ability', 'throttle:vendor-mcp-read'])
            ->get('health', [HealthController::class, 'index'])
            ->name('health');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:orders', 'throttle:vendor-mcp-read'])
            ->group(function (): void {
                Route::get('summary', [SummaryController::class, 'index'])->name('summary');
            });

        Route::middleware(['vendor-mcp.ability:vendor:read', 'throttle:vendor-mcp-read'])
            ->group(function (): void {
                Route::get('store', [StoreController::class, 'show'])->name('store.show');
                Route::get('subscription', [SubscriptionController::class, 'index'])->name('subscription.index');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->patch('store', [StoreController::class, 'update'])->name('store.update');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:products', 'throttle:vendor-mcp-read'])
            ->prefix('products')
            ->as('products.')
            ->group(function (): void {
                Route::get('/', [ProductController::class, 'index'])->name('index');
                Route::get('{id}', [ProductController::class, 'show'])
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:products', 'throttle:vendor-mcp-write'])
            ->prefix('products')
            ->as('products.')
            ->group(function (): void {
                Route::post('/', [ProductWriteController::class, 'store'])->name('store');
                Route::patch('{id}', [ProductWriteController::class, 'update'])
                    ->whereNumber('id')
                    ->name('update');
                Route::delete('{id}', [ProductWriteController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('destroy');

                Route::patch('{id}/pricing', [ProductPricingController::class, 'update'])
                    ->whereNumber('id')
                    ->name('pricing.update');

                Route::post('{id}/variations', [ProductVariationController::class, 'store'])
                    ->whereNumber('id')
                    ->name('variations.store');
                Route::patch('{id}/variations/{variationId}', [ProductVariationController::class, 'update'])
                    ->whereNumber('id')
                    ->whereNumber('variationId')
                    ->name('variations.update');
                Route::delete('{id}/variations/{variationId}', [ProductVariationController::class, 'destroy'])
                    ->whereNumber('id')
                    ->whereNumber('variationId')
                    ->name('variations.destroy');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:inventory', 'throttle:vendor-mcp-write'])
            ->patch('products/{id}/inventory', [ProductInventoryController::class, 'update'])
            ->whereNumber('id')
            ->name('products.inventory.update');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:orders', 'throttle:vendor-mcp-read'])
            ->prefix('orders')
            ->as('orders.')
            ->group(function (): void {
                Route::get('/', [OrderController::class, 'index'])->name('index');
                Route::get('{id}', [OrderController::class, 'show'])
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->patch('orders/{id}/shipment', [OrderShipmentController::class, 'update'])
            ->whereNumber('id')
            ->name('orders.shipment.update');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:payouts', 'throttle:vendor-mcp-read'])
            ->group(function (): void {
                Route::get('revenues', [RevenueController::class, 'index'])->name('revenues.index');
                Route::get('withdrawals', [WithdrawalController::class, 'index'])->name('withdrawals.index');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:payouts', 'throttle:vendor-mcp-write'])
            ->post('withdrawals', [WithdrawalController::class, 'store'])
            ->name('withdrawals.store');
    });
