<?php

use Botble\McpVendorApi\Http\Controllers\CatalogController;
use Botble\McpVendorApi\Http\Controllers\ChartController;
use Botble\McpVendorApi\Http\Controllers\CouponController;
use Botble\McpVendorApi\Http\Controllers\HealthController;
use Botble\McpVendorApi\Http\Controllers\McpProtocolController;
use Botble\McpVendorApi\Http\Controllers\MediaController;
use Botble\McpVendorApi\Http\Controllers\MessageController;
use Botble\McpVendorApi\Http\Controllers\OrderController;
use Botble\McpVendorApi\Http\Controllers\OrderDocumentController;
use Botble\McpVendorApi\Http\Controllers\OrderLifecycleController;
use Botble\McpVendorApi\Http\Controllers\OrderReturnController;
use Botble\McpVendorApi\Http\Controllers\OrderShipmentController;
use Botble\McpVendorApi\Http\Controllers\ProductController;
use Botble\McpVendorApi\Http\Controllers\ProductInventoryController;
use Botble\McpVendorApi\Http\Controllers\ProductPricingController;
use Botble\McpVendorApi\Http\Controllers\ProductTransferController;
use Botble\McpVendorApi\Http\Controllers\ProductVariationController;
use Botble\McpVendorApi\Http\Controllers\ProductVersionController;
use Botble\McpVendorApi\Http\Controllers\ProductWriteController;
use Botble\McpVendorApi\Http\Controllers\RevenueController;
use Botble\McpVendorApi\Http\Controllers\ReviewController;
use Botble\McpVendorApi\Http\Controllers\SettingsController;
use Botble\McpVendorApi\Http\Controllers\ShipmentController;
use Botble\McpVendorApi\Http\Controllers\ShippoShipmentController;
use Botble\McpVendorApi\Http\Controllers\SpecificationController;
use Botble\McpVendorApi\Http\Controllers\StoreController;
use Botble\McpVendorApi\Http\Controllers\SubscriptionCheckoutController;
use Botble\McpVendorApi\Http\Controllers\SubscriptionController;
use Botble\McpVendorApi\Http\Controllers\SubscriptionInvoiceController;
use Botble\McpVendorApi\Http\Controllers\SummaryController;
use Botble\McpVendorApi\Http\Controllers\TableBulkActionController;
use Botble\McpVendorApi\Http\Controllers\VendorLanguageController;
use Botble\McpVendorApi\Http\Controllers\WithdrawalController;
use Botble\McpVendorApi\Http\Middleware\ForceJsonResponse;
use Botble\McpVendorApi\Http\Middleware\McpBearerChallenge;
use Illuminate\Support\Facades\Route;

/*
 * Model Context Protocol endpoint for remote connectors.
 *
 * A connector is given exactly one URL, and it POSTs JSON-RPC to it
 * (initialize, tools/list, tools/call) instead of calling REST resources. The
 * URL is this plugin's published OAuth resource, so the protocol is served from
 * the same origin as the token endpoint. It carries no ability middleware of its
 * own: each tool call is re-dispatched through the REST routes below with the
 * caller's token, where the per-route ability is enforced.
 */
Route::post('api/v1/vendor-mcp', McpProtocolController::class)
    ->middleware([
        ForceJsonResponse::class,
        McpBearerChallenge::class,
        'auth:sanctum',
        'vendor-mcp.store',
        'throttle:vendor-mcp-read',
    ])
    ->name('mcp-vendor-api.protocol');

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

        // The dashboard revenue chart: the same per-day, per-currency series the
        // panel's dashboard widget draws.
        Route::middleware(['vendor-mcp.ability:vendor:read', 'throttle:vendor-mcp-read'])
            ->get('chart/month', [ChartController::class, 'month'])
            ->name('chart.month');

        Route::middleware(['vendor-mcp.ability:vendor:read', 'throttle:vendor-mcp-read'])
            ->group(function (): void {
                Route::get('store', [StoreController::class, 'show'])->name('store.show');
                Route::get('subscription', [SubscriptionController::class, 'index'])->name('subscription.index');
                Route::get('subscription/plans', [SubscriptionController::class, 'plans'])->name('subscription.plans');
                Route::get('subscription/invoices', [SubscriptionInvoiceController::class, 'index'])
                    ->name('subscription.invoices.index');
                Route::get('subscription/invoices/{id}', [SubscriptionInvoiceController::class, 'show'])
                    ->whereNumber('id')
                    ->name('subscription.invoices.show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->prefix('subscription')
            ->as('subscription.')
            ->group(function (): void {
                Route::post('checkout', [SubscriptionCheckoutController::class, 'store'])
                    ->name('checkout');
                Route::patch('auto-renew', [SubscriptionCheckoutController::class, 'updateAutoRenew'])
                    ->name('auto-renew.update');
                Route::patch('cancel', [SubscriptionCheckoutController::class, 'cancel'])
                    ->name('cancel');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->patch('store', [StoreController::class, 'update'])->name('store.update');

        Route::middleware(['vendor-mcp.ability:vendor:read', 'throttle:vendor-mcp-read'])
            ->get('settings', [SettingsController::class, 'show'])->name('settings.show');

        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->patch('settings/tax-information', [SettingsController::class, 'updateTax'])
            ->name('settings.tax.update');

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:payouts', 'throttle:vendor-mcp-write'])
            ->patch('settings/payout-information', [SettingsController::class, 'updatePayout'])
            ->name('settings.payout.update');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:products', 'throttle:vendor-mcp-read'])
            ->prefix('products')
            ->as('products.')
            ->group(function (): void {
                Route::get('/', [ProductController::class, 'index'])->name('index');

                // Registered before the {id} route and named distinctly; {id} is
                // constrained to a number, so 'export' can never be read as an id.
                Route::get('export', [ProductTransferController::class, 'export'])->name('export');

                // The panel's import/products/download-example route, also named
                // distinctly and constrained the same way.
                Route::post('template', [ProductTransferController::class, 'template'])->name('template');

                Route::get('{id}', [ProductController::class, 'show'])
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:products', 'throttle:vendor-mcp-write'])
            ->prefix('products')
            ->as('products.')
            ->group(function (): void {
                Route::post('import', [ProductTransferController::class, 'import'])->name('import');

                // The panel's validateData step: the import's own planner, no writes.
                Route::post('validate-import', [ProductTransferController::class, 'validateImport'])
                    ->name('validate-import');

                Route::post('create-when-creating-order', [ProductWriteController::class, 'createForOrder'])
                    ->name('create-when-creating-order');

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

                Route::post('{id}/versions/generate', [ProductVersionController::class, 'generate'])
                    ->whereNumber('id')
                    ->name('versions.generate');
                Route::patch('{id}/versions', [ProductVersionController::class, 'updateAll'])
                    ->whereNumber('id')
                    ->name('versions.update');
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
                Route::get('{id}/documents/{document}', [OrderDocumentController::class, 'show'])
                    ->whereNumber('id')
                    ->whereIn('document', ['invoice', 'shipping_label', 'payment_proof'])
                    ->name('documents.show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->patch('orders/{id}/shipment', [OrderShipmentController::class, 'update'])
            ->whereNumber('id')
            ->name('orders.shipment.update');

        // The vendor dashboard's Shippo order panel: the quoted shipment, its
        // rates, and the two writes of the panel (buy the label, switch rate).
        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:orders', 'throttle:vendor-mcp-read'])
            ->prefix('orders/{id}/shippo')
            ->as('orders.shippo.')
            ->whereNumber('id')
            ->group(function (): void {
                Route::get('/', [ShippoShipmentController::class, 'show'])->name('show');
                Route::get('rates', [ShippoShipmentController::class, 'rates'])->name('rates');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->prefix('orders/{id}/shippo')
            ->as('orders.shippo.')
            ->whereNumber('id')
            ->group(function (): void {
                Route::post('transaction', [ShippoShipmentController::class, 'createTransaction'])
                    ->name('transaction');
                Route::patch('rate', [ShippoShipmentController::class, 'updateRate'])
                    ->name('rate.update');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->prefix('orders')
            ->as('orders.')
            ->whereNumber('id')
            ->group(function (): void {
                Route::delete('{id}', [OrderController::class, 'destroy'])->name('destroy');
                // The panel's order edit form (`POST vendor/orders/edit/{order}`):
                // only its two note fields are writable after the order exists.
                Route::post('{id}/edit', [OrderLifecycleController::class, 'updateNotes'])->name('edit');
                Route::patch('{id}/confirm', [OrderLifecycleController::class, 'confirm'])->name('confirm');
                Route::patch('{id}/cancel', [OrderLifecycleController::class, 'cancel'])->name('cancel');
                Route::patch('{id}/address', [OrderLifecycleController::class, 'updateAddress'])->name('address.update');
                Route::post('{id}/resend-confirmation', [OrderLifecycleController::class, 'resendConfirmation'])
                    ->name('confirmation.resend');
                Route::patch('{id}/cod-status', [OrderShipmentController::class, 'updateCodStatus'])
                    ->name('cod-status.update');
            });

        // The dashboard's shipments screen: list, one shipment with its history.
        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:orders', 'throttle:vendor-mcp-read'])
            ->prefix('shipments')
            ->as('shipments.')
            ->group(function (): void {
                Route::get('/', [ShipmentController::class, 'index'])->name('index');
                Route::get('{id}', [ShipmentController::class, 'show'])
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->delete('shipments/{id}', [ShipmentController::class, 'destroy'])
            ->whereNumber('id')
            ->name('shipments.destroy');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:orders', 'throttle:vendor-mcp-read'])
            ->prefix('returns')
            ->as('returns.')
            ->group(function (): void {
                Route::get('/', [OrderReturnController::class, 'index'])->name('index');
                Route::get('{id}', [OrderReturnController::class, 'show'])
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->patch('returns/{id}', [OrderReturnController::class, 'update'])
            ->whereNumber('id')
            ->name('returns.update');

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:orders', 'throttle:vendor-mcp-write'])
            ->delete('returns/{id}', [OrderReturnController::class, 'destroy'])
            ->whereNumber('id')
            ->name('returns.destroy');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:payouts', 'throttle:vendor-mcp-read'])
            ->group(function (): void {
                Route::get('revenues', [RevenueController::class, 'index'])->name('revenues.index');
                Route::get('withdrawals', [WithdrawalController::class, 'index'])->name('withdrawals.index');
                Route::get('withdrawals/{id}', [WithdrawalController::class, 'show'])
                    ->whereNumber('id')
                    ->name('withdrawals.show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:payouts', 'throttle:vendor-mcp-write'])
            ->post('withdrawals', [WithdrawalController::class, 'store'])
            ->name('withdrawals.store');

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:payouts', 'throttle:vendor-mcp-write'])
            ->patch('withdrawals/{id}', [WithdrawalController::class, 'update'])
            ->whereNumber('id')
            ->name('withdrawals.update');

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:products', 'throttle:vendor-mcp-read'])
            ->group(function (): void {
                Route::get('attributes', [CatalogController::class, 'attributes'])->name('attributes.index');
                Route::get('tags', [CatalogController::class, 'tags'])->name('tags.index');

                Route::get('coupons', [CouponController::class, 'index'])->name('coupons.index');

                // Browsing the store media library: listing and one file. The
                // upload itself lives in the write group below.
                Route::get('media', [MediaController::class, 'index'])->name('media.index');
                Route::get('media/{id}', [MediaController::class, 'show'])
                    ->whereNumber('id')
                    ->name('media.show');

                Route::get('reviews', [ReviewController::class, 'index'])->name('reviews.index');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:products', 'throttle:vendor-mcp-write'])
            ->group(function (): void {
                Route::patch('products/{id}/tags', [CatalogController::class, 'updateTags'])
                    ->whereNumber('id')
                    ->name('products.tags.update');
                Route::patch('products/{id}/relations', [CatalogController::class, 'updateRelations'])
                    ->whereNumber('id')
                    ->name('products.relations.update');

                Route::post('coupons/generate-code', [CouponController::class, 'generateCode'])
                    ->name('coupons.generate-code');
                Route::post('coupons', [CouponController::class, 'store'])->name('coupons.store');
                Route::delete('coupons/{id}', [CouponController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('coupons.destroy');
            });

        Route::middleware(['vendor-mcp.ability:vendor:read,vendor:products', 'throttle:vendor-mcp-read'])
            ->prefix('specifications')
            ->as('specifications.')
            ->group(function (): void {
                Route::get('groups', [SpecificationController::class, 'groups'])->name('groups.index');
                Route::get('attributes', [SpecificationController::class, 'attributes'])->name('attributes.index');
                Route::get('tables', [SpecificationController::class, 'tables'])->name('tables.index');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:products', 'throttle:vendor-mcp-write'])
            ->prefix('specifications')
            ->as('specifications.')
            ->group(function (): void {
                Route::post('groups', [SpecificationController::class, 'storeGroup'])->name('groups.store');
                Route::patch('groups/{id}', [SpecificationController::class, 'updateGroup'])
                    ->whereNumber('id')
                    ->name('groups.update');
                Route::delete('groups/{id}', [SpecificationController::class, 'destroyGroup'])
                    ->whereNumber('id')
                    ->name('groups.destroy');

                Route::post('attributes', [SpecificationController::class, 'storeAttribute'])->name('attributes.store');
                Route::patch('attributes/{id}', [SpecificationController::class, 'updateAttribute'])
                    ->whereNumber('id')
                    ->name('attributes.update');
                Route::delete('attributes/{id}', [SpecificationController::class, 'destroyAttribute'])
                    ->whereNumber('id')
                    ->name('attributes.destroy');

                Route::post('tables', [SpecificationController::class, 'storeTable'])->name('tables.store');
                Route::patch('tables/{id}', [SpecificationController::class, 'updateTable'])
                    ->whereNumber('id')
                    ->name('tables.update');
                Route::delete('tables/{id}', [SpecificationController::class, 'destroyTable'])
                    ->whereNumber('id')
                    ->name('tables.destroy');
            });

        Route::middleware(['vendor-mcp.ability:vendor:read', 'throttle:vendor-mcp-read'])
            ->prefix('messages')
            ->as('messages.')
            ->group(function (): void {
                Route::get('/', [MessageController::class, 'index'])->name('index');
                Route::get('{id}', [MessageController::class, 'show'])
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->delete('messages/{id}', [MessageController::class, 'destroy'])
            ->whereNumber('id')
            ->name('messages.destroy');

        // The panel's delete-many modal (`POST vendor/tables/bulk-actions`).
        // The body names one of three fixed vendor tables, never a class name.
        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->post('tables/bulk-actions', TableBulkActionController::class)
            ->name('tables.bulk-actions');

        Route::middleware(['vendor-mcp.ability:vendor:read', 'throttle:vendor-mcp-read'])
            ->get('settings/language', [VendorLanguageController::class, 'show'])
            ->name('settings.language.show');

        Route::middleware(['vendor-mcp.ability:vendor:write', 'throttle:vendor-mcp-write'])
            ->patch('settings/language', [VendorLanguageController::class, 'update'])
            ->name('settings.language.update');

        Route::middleware(['vendor-mcp.ability:vendor:write,vendor:products', 'throttle:vendor-mcp-write'])
            ->post('media', [MediaController::class, 'store'])
            ->name('media.store');
    });
