<?php

use Botble\Ecommerce\Http\Middleware\RedirectIfNotCustomer;
use Botble\McpVendorApi\Http\Controllers\VendorMcpGuideController;
use Botble\McpVendorApi\Http\Controllers\VendorMcpTokenController;
use Illuminate\Support\Facades\Route;

/*
 * Vendor self-service MCP setup. Uses the vendor's own customer session, so a vendor
 * gets, rotates and revokes their credential from the browser — no SSH, no artisan and
 * no administrator in the loop.
 *
 * Every route resolves the vendor from the session; none accepts a vendor or store id.
 */
if (! config('plugins.mcp-vendor-api.general.self_service.enabled', true)) {
    return;
}

Route::middleware(['web', RedirectIfNotCustomer::class])
    ->prefix(trim((string) config('plugins.mcp-vendor-api.general.self_service.path', 'vendor/mcp'), '/'))
    ->as('mcp-vendor-api.vendor.')
    ->group(function (): void {
        Route::get('/', [VendorMcpTokenController::class, 'index'])->name('index');

        // The published guide a vendor can read before connecting anything.
        Route::get('guide', VendorMcpGuideController::class)->name('guide');

        Route::post('client', [VendorMcpTokenController::class, 'storeClient'])->name('credentials.store');
        Route::delete('connections/{family}', [VendorMcpTokenController::class, 'destroyConnection'])
            ->where('family', '[A-Za-z0-9]+')
            ->name('connections.destroy');

        Route::post('tokens', [VendorMcpTokenController::class, 'store'])->name('tokens.store');
        Route::delete('tokens', [VendorMcpTokenController::class, 'destroyAll'])->name('tokens.destroy-all');
        Route::delete('tokens/{token}', [VendorMcpTokenController::class, 'destroy'])
            ->whereNumber('token')
            ->name('tokens.destroy');
    });
