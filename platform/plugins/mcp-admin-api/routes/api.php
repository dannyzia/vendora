<?php

use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpAdminApi\Http\Controllers\AdminHealthController;
use Botble\McpAdminApi\Http\Controllers\CurrencyController;
use Botble\McpAdminApi\Http\Controllers\CustomerAddressController;
use Botble\McpAdminApi\Http\Controllers\CustomerController;
use Botble\McpAdminApi\Http\Controllers\CustomerWriteController;
use Botble\McpAdminApi\Http\Controllers\FlashSaleController;
use Botble\McpAdminApi\Http\Controllers\InvoiceController;
use Botble\McpAdminApi\Http\Controllers\InvoiceSettingsController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\MarketplaceSettingsController as MarketplaceSettingsApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\MessageController as MessageApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\ReportController as MarketplaceReportApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\RevenueController as RevenueApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\StoreVerificationController as StoreVerificationApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\SubscriptionPlanController as SubscriptionPlanApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\UnverifiedVendorController as UnverifiedVendorApiController;
use Botble\McpAdminApi\Http\Controllers\Marketplace\VendorSubscriptionController as VendorSubscriptionApiController;
use Botble\McpAdminApi\Http\Controllers\MediaController;
use Botble\McpAdminApi\Http\Controllers\OrderController;
use Botble\McpAdminApi\Http\Controllers\OrderPaymentController;
use Botble\McpAdminApi\Http\Controllers\OrderWriteController;
use Botble\McpAdminApi\Http\Controllers\ProductController;
use Botble\McpAdminApi\Http\Controllers\ProductInventoryController;
use Botble\McpAdminApi\Http\Controllers\ProductPricingController;
use Botble\McpAdminApi\Http\Controllers\ProductVariationController;
use Botble\McpAdminApi\Http\Controllers\ProductWriteController;
use Botble\McpAdminApi\Http\Controllers\ResourceController;
use Botble\McpAdminApi\Http\Controllers\ShippingMethodController;
use Botble\McpAdminApi\Http\Controllers\ShippingRuleItemController;
use Botble\McpAdminApi\Http\Controllers\StoreAdminController;
use Botble\McpAdminApi\Http\Controllers\StoreController;
use Botble\McpAdminApi\Http\Controllers\StoreWriteController;
use Botble\McpAdminApi\Http\Controllers\SummaryController;
use Botble\McpAdminApi\Http\Controllers\System\AppearanceController;
use Botble\McpAdminApi\Http\Controllers\System\BackupController;
use Botble\McpAdminApi\Http\Controllers\System\LanguageController;
use Botble\McpAdminApi\Http\Controllers\System\MaintenanceController;
use Botble\McpAdminApi\Http\Controllers\System\MenuController;
use Botble\McpAdminApi\Http\Controllers\System\PluginController;
use Botble\McpAdminApi\Http\Controllers\System\RoleController;
use Botble\McpAdminApi\Http\Controllers\System\SettingsController;
use Botble\McpAdminApi\Http\Controllers\System\SystemInfoController;
use Botble\McpAdminApi\Http\Controllers\System\TokenController;
use Botble\McpAdminApi\Http\Controllers\System\UserController;
use Botble\McpAdminApi\Http\Controllers\System\WidgetController;
use Botble\McpAdminApi\Http\Controllers\TaxController;
use Botble\McpAdminApi\Http\Controllers\TaxRuleController;
use Botble\McpAdminApi\Http\Controllers\VendorControlController;
use Botble\McpAdminApi\Http\Controllers\WithdrawalController;
use Botble\McpAdminApi\Http\Controllers\WithdrawalWriteController;
use Botble\McpAdminApi\Http\Middleware\EnsureAdminSanctumUser;
use Botble\McpAdminApi\Http\Middleware\ForceJsonResponse;
use Botble\Media\Models\MediaFile;
use Illuminate\Support\Facades\Route;

Route::prefix('api/v1/admin-mcp')
    ->middleware([
        ForceJsonResponse::class,
        'auth:sanctum',
        EnsureAdminSanctumUser::class,
    ])
    ->as('mcp-admin-api.')
    ->group(function (): void {
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-read'])
            ->group(function (): void {
                Route::get('health', [AdminHealthController::class, 'index'])->name('health');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.report.index',
        ])->group(function (): void {
            Route::get('summary', [SummaryController::class, 'index'])->name('summary');
        });

        // Registry-driven generic CRUD. Per-resource Botble permissions are
        // enforced inside ResourceController because the flag depends on the
        // {resource} route parameter.
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-read'])
            ->prefix('resources')
            ->as('resources.')
            ->group(function (): void {
                Route::get('/', [ResourceController::class, 'index'])->name('index');
                Route::get('{resource}', [ResourceController::class, 'list'])
                    ->where('resource', '[a-z0-9_-]+')
                    ->name('list');
                Route::get('{resource}/{id}', [ResourceController::class, 'show'])
                    ->where('resource', '[a-z0-9_-]+')
                    ->whereNumber('id')
                    ->name('show');
            });

        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->prefix('resources')
            ->as('resources.')
            ->group(function (): void {
                Route::post('{resource}', [ResourceController::class, 'store'])
                    ->where('resource', '[a-z0-9_-]+')
                    ->name('store');
                Route::patch('{resource}/{id}', [ResourceController::class, 'update'])
                    ->where('resource', '[a-z0-9_-]+')
                    ->whereNumber('id')
                    ->name('update');
                Route::delete('{resource}/{id}', [ResourceController::class, 'destroy'])
                    ->where('resource', '[a-z0-9_-]+')
                    ->whereNumber('id')
                    ->name('destroy');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:products.index',
        ])->group(function (): void {
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('products/{id}', [ProductController::class, 'show'])
                ->whereNumber('id')
                ->name('products.show');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.product-inventory.index',
        ])->group(function (): void {
            Route::get('inventory/low-stock', [ProductController::class, 'lowStock'])
                ->name('inventory.low-stock');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:orders.index',
        ])->group(function (): void {
            Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{id}', [OrderController::class, 'show'])
                ->whereNumber('id')
                ->name('orders.show');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:customers.index',
        ])->group(function (): void {
            Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{id}/addresses', [CustomerAddressController::class, 'index'])
                ->whereNumber('id')
                ->name('customers.addresses.index');
        });

        // Customer writes. The Botble permission depends on the operation (create,
        // edit, destroy, or the panel's customers.index for verify-email), so it is
        // checked inside the controllers.
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::post('customers', [CustomerWriteController::class, 'store'])->name('customers.store');
                Route::patch('customers/{id}', [CustomerWriteController::class, 'update'])
                    ->whereNumber('id')
                    ->name('customers.update');
                Route::delete('customers/{id}', [CustomerWriteController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('customers.destroy');
                Route::post('customers/{id}/email', [CustomerWriteController::class, 'updateEmail'])
                    ->whereNumber('id')
                    ->name('customers.email.update');
                Route::post('customers/{id}/verify-email', [CustomerWriteController::class, 'verifyEmail'])
                    ->whereNumber('id')
                    ->name('customers.verify-email');
                Route::post('customers/{id}/resend-verification-email', [CustomerWriteController::class, 'resendVerificationEmail'])
                    ->whereNumber('id')
                    ->name('customers.resend-verification-email');

                Route::post('customers/{id}/addresses', [CustomerAddressController::class, 'store'])
                    ->whereNumber('id')
                    ->name('customers.addresses.store');
                Route::patch('customers/{id}/addresses/{addressId}', [CustomerAddressController::class, 'update'])
                    ->whereNumber('id')
                    ->whereNumber('addressId')
                    ->name('customers.addresses.update');
                Route::delete('customers/{id}/addresses/{addressId}', [CustomerAddressController::class, 'destroy'])
                    ->whereNumber('id')
                    ->whereNumber('addressId')
                    ->name('customers.addresses.destroy');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:tax.index',
        ])->group(function (): void {
            Route::get('taxes', [TaxController::class, 'index'])->name('taxes.index');
        });

        // The tax-rule group uses the panel's own ecommerce.settings.taxes flag.
        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.settings.taxes',
        ])->group(function (): void {
            Route::get('taxes/{taxId}/rules', [TaxRuleController::class, 'index'])
                ->whereNumber('taxId')
                ->name('taxes.rules.index');
        });

        // Tax and tax-rule writes check their Botble permission inside the
        // controllers, because the flag differs per action.
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::post('taxes', [TaxController::class, 'store'])->name('taxes.store');
                Route::patch('taxes/{id}', [TaxController::class, 'update'])
                    ->whereNumber('id')
                    ->name('taxes.update');
                Route::delete('taxes/{id}', [TaxController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('taxes.destroy');
                Route::post('taxes/{id}/default', [TaxController::class, 'setDefault'])
                    ->whereNumber('id')
                    ->name('taxes.default');

                Route::post('taxes/{taxId}/rules', [TaxRuleController::class, 'store'])
                    ->whereNumber('taxId')
                    ->name('taxes.rules.store');
                Route::patch('taxes/{taxId}/rules/{id}', [TaxRuleController::class, 'update'])
                    ->whereNumber('taxId')
                    ->whereNumber('id')
                    ->name('taxes.rules.update');
                Route::delete('taxes/{taxId}/rules/{id}', [TaxRuleController::class, 'destroy'])
                    ->whereNumber('taxId')
                    ->whereNumber('id')
                    ->name('taxes.rules.destroy');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.settings.shipping',
        ])->group(function (): void {
            Route::get('shipping/methods', [ShippingMethodController::class, 'index'])->name('shipping.methods.index');
            Route::get('shipping/rules/{ruleId}/items', [ShippingRuleItemController::class, 'index'])
                ->whereNumber('ruleId')
                ->name('shipping.rules.items.index');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.settings.currencies',
        ])->group(function (): void {
            Route::get('currencies', [CurrencyController::class, 'index'])->name('currencies.index');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.settings.invoices',
        ])->group(function (): void {
            Route::get('invoice-settings', [InvoiceSettingsController::class, 'settings'])
                ->name('invoice-settings.index');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.invoice-template.index',
        ])->group(function (): void {
            Route::get('invoice-templates', [InvoiceSettingsController::class, 'templates'])
                ->name('invoice-templates.index');
        });

        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::patch('invoice-settings', [InvoiceSettingsController::class, 'updateSettings'])
                    ->name('invoice-settings.update');
                Route::patch('invoice-templates/{template}', [InvoiceSettingsController::class, 'saveTemplate'])
                    ->where('template', '[a-z0-9_-]+')
                    ->name('invoice-templates.update');
                Route::post('invoice-templates/{template}/reset', [InvoiceSettingsController::class, 'resetTemplate'])
                    ->where('template', '[a-z0-9_-]+')
                    ->name('invoice-templates.reset');
            });

        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::patch('currencies', [CurrencyController::class, 'update'])->name('currencies.update');
                Route::post('currencies/refresh-rates', [CurrencyController::class, 'refreshRates'])
                    ->name('currencies.refresh-rates');
            });

        // Store delete and vendor block/unblock reuse the panel's own permission flags.
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::delete('stores/{id}', [StoreAdminController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('stores.destroy');

                Route::post('vendors/{id}/block', [VendorControlController::class, 'block'])
                    ->whereNumber('id')
                    ->name('vendors.block');
                Route::post('vendors/{id}/unblock', [VendorControlController::class, 'unblock'])
                    ->whereNumber('id')
                    ->name('vendors.unblock');
            });

        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::post('shipping/regions', [ShippingMethodController::class, 'createRegion'])
                    ->name('shipping.regions.store');
                Route::delete('shipping/regions/{id}', [ShippingMethodController::class, 'destroyRegion'])
                    ->whereNumber('id')
                    ->name('shipping.regions.destroy');
                Route::post('shipping/rules', [ShippingMethodController::class, 'storeRule'])
                    ->name('shipping.rules.store');
                Route::patch('shipping/rules/{id}', [ShippingMethodController::class, 'updateRule'])
                    ->whereNumber('id')
                    ->name('shipping.rules.update');
                Route::delete('shipping/rules/{id}', [ShippingMethodController::class, 'destroyRule'])
                    ->whereNumber('id')
                    ->name('shipping.rules.destroy');
                Route::post('shipping/rules/{ruleId}/items', [ShippingRuleItemController::class, 'store'])
                    ->whereNumber('ruleId')
                    ->name('shipping.rules.items.store');
                Route::patch('shipping/rule-items/{id}', [ShippingRuleItemController::class, 'update'])
                    ->whereNumber('id')
                    ->name('shipping.rule-items.update');
                Route::delete('shipping/rule-items/{id}', [ShippingRuleItemController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('shipping.rule-items.destroy');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:flash-sale.index',
        ])->group(function (): void {
            Route::get('flash-sales', [FlashSaleController::class, 'index'])->name('flash-sales.index');
            Route::get('flash-sales/{id}', [FlashSaleController::class, 'show'])
                ->whereNumber('id')
                ->name('flash-sales.show');
        });

        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::post('flash-sales', [FlashSaleController::class, 'store'])->name('flash-sales.store');
                Route::patch('flash-sales/{id}', [FlashSaleController::class, 'update'])
                    ->whereNumber('id')
                    ->name('flash-sales.update');
                Route::delete('flash-sales/{id}', [FlashSaleController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('flash-sales.destroy');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-read',
            'mcp.admin.permission:ecommerce.invoice.index',
        ])->group(function (): void {
            Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('invoices/{id}', [InvoiceController::class, 'show'])
                ->whereNumber('id')
                ->name('invoices.show');
        });

        // Invoice generation and delete. The Botble permission differs per action
        // (ecommerce.invoice.edit for generation, ecommerce.invoice.destroy for a
        // delete), so the controllers check it.
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::post('invoices/generate', [InvoiceController::class, 'generate'])
                    ->name('invoices.generate');
                Route::delete('invoices/{id}', [InvoiceController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('invoices.destroy');
            });

        if (is_plugin_active('marketplace')) {
            Route::middleware([
                'mcp.admin.ability',
                'throttle:mcp-admin-read',
                'mcp.admin.permission:marketplace.store.index',
            ])->group(function (): void {
                Route::get('stores', [StoreController::class, 'index'])->name('stores.index');
            });

            Route::middleware([
                'mcp.admin.ability',
                'throttle:mcp-admin-read',
                'mcp.admin.permission:marketplace.withdrawal.index',
            ])->group(function (): void {
                Route::get('withdrawals', [WithdrawalController::class, 'index'])->name('withdrawals.index');
            });

            Route::middleware([
                'mcp.admin.ability',
                'throttle:mcp-admin-read',
                'mcp.admin.permission:marketplace.reports',
            ])->group(function (): void {
                Route::get('marketplace/reports', [MarketplaceReportApiController::class, 'index'])
                    ->name('marketplace.reports.index');
                Route::get('marketplace/reports/{report}', [MarketplaceReportApiController::class, 'show'])
                    ->where('report', '[a-z-]+')
                    ->name('marketplace.reports.show');
            });

            // Store and withdrawal writes check their Botble permission inside the
            // controller so the dry-run and confirmation gates stay in one place.
            Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
                ->group(function (): void {
                    Route::post('stores', [StoreWriteController::class, 'store'])->name('stores.store');
                    Route::patch('stores/{id}', [StoreWriteController::class, 'update'])
                        ->whereNumber('id')
                        ->name('stores.update');
                    Route::patch('withdrawals/{id}', [WithdrawalWriteController::class, 'update'])
                        ->whereNumber('id')
                        ->name('withdrawals.update');
                });
        }

        if (class_exists(MediaFile::class)) {
            Route::middleware([
                'mcp.admin.ability',
                'throttle:mcp-admin-read',
                'mcp.admin.permission:files.index',
            ])->group(function (): void {
                Route::get('media', [MediaController::class, 'index'])->name('media.index');
            });

            Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
                ->group(function (): void {
                    Route::post('media/folders', [MediaController::class, 'storeFolder'])->name('media.folders.store');
                    Route::post('media/upload', [MediaController::class, 'upload'])->name('media.upload');
                    Route::delete('media/{type}/{id}', [MediaController::class, 'destroy'])
                        ->where('type', 'files|folders')
                        ->whereNumber('id')
                        ->name('media.destroy');
                });
        }

        // Full product writes and variations. The Botble permission depends on the
        // operation, so it is checked inside the controllers.
        Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::post('products', [ProductWriteController::class, 'store'])->name('products.store');
                Route::patch('products/{id}', [ProductWriteController::class, 'update'])
                    ->whereNumber('id')
                    ->name('products.update');
                Route::delete('products/{id}', [ProductWriteController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('products.destroy');
                Route::post('products/{id}/duplicate', [ProductWriteController::class, 'duplicate'])
                    ->whereNumber('id')
                    ->name('products.duplicate');

                Route::post('products/{id}/variations', [ProductVariationController::class, 'store'])
                    ->whereNumber('id')
                    ->name('products.variations.store');
                Route::patch('products/{id}/variations/{variationId}', [ProductVariationController::class, 'update'])
                    ->whereNumber('id')
                    ->whereNumber('variationId')
                    ->name('products.variations.update');
                Route::delete('products/{id}/variations/{variationId}', [ProductVariationController::class, 'destroy'])
                    ->whereNumber('id')
                    ->whereNumber('variationId')
                    ->name('products.variations.destroy');

                Route::patch('orders/{id}', [OrderWriteController::class, 'update'])
                    ->whereNumber('id')
                    ->name('orders.update');
                Route::patch('orders/{id}/shipment', [OrderWriteController::class, 'shipment'])
                    ->whereNumber('id')
                    ->name('orders.shipment.update');
                Route::post('orders/{id}/confirm-payment', [OrderPaymentController::class, 'confirm'])
                    ->whereNumber('id')
                    ->name('orders.confirm-payment');
                Route::post('orders/{id}/refund', [OrderPaymentController::class, 'refund'])
                    ->whereNumber('id')
                    ->name('orders.refund');
            });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-write',
            'mcp.admin.permission:ecommerce.product-inventory.edit',
        ])->group(function (): void {
            Route::patch('products/{id}/inventory', [ProductInventoryController::class, 'update'])
                ->whereNumber('id')
                ->name('products.inventory.update');
        });

        Route::middleware([
            'mcp.admin.ability',
            'throttle:mcp-admin-write',
            'mcp.admin.permission:ecommerce.product-prices.edit',
        ])->group(function (): void {
            Route::patch('products/{id}/pricing', [ProductPricingController::class, 'update'])
                ->whereNumber('id')
                ->name('products.pricing.update');
        });

        // Platform administration. Every route requires the dedicated mcp:system
        // ability, so a catalog token (mcp:read/mcp:write/mcp:delete) gets a 403
        // here even when its admin user has every Botble permission.
        Route::prefix('system')
            ->as('system.')
            ->group(function (): void {
                $read = ['mcp.admin.system', 'throttle:mcp-admin-read'];
                $write = ['mcp.admin.system', 'throttle:mcp-admin-write'];

                Route::middleware($read)->get('info', [SystemInfoController::class, 'info'])->name('info');
                Route::middleware($write)->post('cache/clear', [SystemInfoController::class, 'clearCache'])->name('cache.clear');

                Route::middleware($read)->get('settings', [SettingsController::class, 'index'])->name('settings.index');
                Route::middleware($write)->patch('settings', [SettingsController::class, 'update'])->name('settings.update');

                Route::middleware($read)->get('appearance/theme-options', [AppearanceController::class, 'themeOptions'])->name('appearance.theme-options');
                Route::middleware($write)->patch('appearance/theme-options', [AppearanceController::class, 'updateThemeOptions'])->name('appearance.theme-options.update');
                Route::middleware($read)->get('appearance/custom-code', [AppearanceController::class, 'customCode'])->name('appearance.custom-code');
                Route::middleware($write)->patch('appearance/custom-code', [AppearanceController::class, 'updateCustomCode'])->name('appearance.custom-code.update');

                Route::middleware($read)->get('appearance/menus', [MenuController::class, 'index'])->name('appearance.menus.index');
                Route::middleware($read)->get('appearance/menus/{id}', [MenuController::class, 'show'])
                    ->whereNumber('id')
                    ->name('appearance.menus.show');
                Route::middleware($write)->post('appearance/menus', [MenuController::class, 'store'])->name('appearance.menus.store');
                Route::middleware($write)->patch('appearance/menus/{id}', [MenuController::class, 'update'])
                    ->whereNumber('id')
                    ->name('appearance.menus.update');
                Route::middleware($write)->delete('appearance/menus/{id}', [MenuController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('appearance.menus.destroy');

                Route::middleware($read)->get('appearance/widgets', [WidgetController::class, 'index'])->name('appearance.widgets.index');
                Route::middleware($write)->post('appearance/widgets', [WidgetController::class, 'store'])->name('appearance.widgets.store');
                Route::middleware($write)->patch('appearance/widgets/reorder', [WidgetController::class, 'reorder'])->name('appearance.widgets.reorder');
                Route::middleware($write)->patch('appearance/widgets/{id}', [WidgetController::class, 'update'])
                    ->whereNumber('id')
                    ->name('appearance.widgets.update');
                Route::middleware($write)->delete('appearance/widgets/{id}', [WidgetController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('appearance.widgets.destroy');

                Route::middleware($read)->get('plugins', [PluginController::class, 'index'])->name('plugins.index');
                // Aliases may contain dots (e.g. fob-plugin-manager-1.0.1, copies that
                // keep the version in the folder name). The negative lookahead keeps
                // path traversal segment `..` from ever matching.
                Route::middleware($write)->post('plugins/{alias}/activate', [PluginController::class, 'activate'])
                    ->where('alias', '(?!.*\.\.)[A-Za-z0-9._-]+')
                    ->name('plugins.activate');
                Route::middleware($write)->post('plugins/{alias}/deactivate', [PluginController::class, 'deactivate'])
                    ->where('alias', '(?!.*\.\.)[A-Za-z0-9._-]+')
                    ->name('plugins.deactivate');

                Route::middleware($read)->get('maintenance', [MaintenanceController::class, 'status'])->name('maintenance.status');
                Route::middleware($write)->post('maintenance/enable', [MaintenanceController::class, 'enable'])->name('maintenance.enable');
                Route::middleware($write)->post('maintenance/disable', [MaintenanceController::class, 'disable'])->name('maintenance.disable');

                Route::middleware($read)->get('backups', [BackupController::class, 'index'])->name('backups.index');
                Route::middleware($write)->post('backups', [BackupController::class, 'store'])->name('backups.store');
                Route::middleware($write)->delete('backups/{key}', [BackupController::class, 'destroy'])
                    ->where('key', '[0-9\-]+')
                    ->name('backups.destroy');

                Route::middleware($read)->get('languages', [LanguageController::class, 'index'])->name('languages.index');
                Route::middleware($write)->post('languages', [LanguageController::class, 'store'])->name('languages.store');
                Route::middleware($write)->patch('languages/{id}', [LanguageController::class, 'update'])
                    ->whereNumber('id')
                    ->name('languages.update');
                Route::middleware($write)->delete('languages/{id}', [LanguageController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('languages.destroy');

                Route::middleware($read)->get('permissions', [RoleController::class, 'permissions'])->name('permissions.index');

                Route::middleware($read)->get('users', [UserController::class, 'index'])->name('users.index');
                Route::middleware($read)->get('users/{id}', [UserController::class, 'show'])
                    ->whereNumber('id')
                    ->name('users.show');
                Route::middleware($write)->post('users', [UserController::class, 'store'])->name('users.store');
                Route::middleware($write)->patch('users/{id}', [UserController::class, 'update'])
                    ->whereNumber('id')
                    ->name('users.update');
                Route::middleware($write)->delete('users/{id}', [UserController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('users.destroy');

                Route::middleware($read)->get('roles', [RoleController::class, 'index'])->name('roles.index');
                Route::middleware($read)->get('roles/{id}', [RoleController::class, 'show'])
                    ->whereNumber('id')
                    ->name('roles.show');
                Route::middleware($write)->post('roles', [RoleController::class, 'store'])->name('roles.store');
                Route::middleware($write)->patch('roles/{id}', [RoleController::class, 'update'])
                    ->whereNumber('id')
                    ->name('roles.update');
                Route::middleware($write)->delete('roles/{id}', [RoleController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('roles.destroy');

                Route::middleware($read)->get('tokens', [TokenController::class, 'index'])->name('tokens.index');
                Route::middleware($write)->post('tokens', [TokenController::class, 'store'])->name('tokens.store');
                Route::middleware($write)->delete('tokens/{id}', [TokenController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('tokens.destroy');
            });

        // Marketplace subscriptions: plans and the vendor approval queue. The Botble
        // permission flag differs per operation, so it is enforced inside the
        // controllers, like stores and withdrawals.
        if (class_exists(VendorSubscription::class)) {
            Route::prefix('marketplace')->group(function (): void {
                Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-read'])
                    ->group(function (): void {
                        Route::get('subscription-plans', [SubscriptionPlanApiController::class, 'index'])
                            ->name('marketplace.subscription-plans.index');
                        Route::get('subscription-plans/{id}', [SubscriptionPlanApiController::class, 'show'])
                            ->whereNumber('id')
                            ->name('marketplace.subscription-plans.show');
                        Route::get('vendor-subscriptions', [VendorSubscriptionApiController::class, 'index'])
                            ->name('marketplace.vendor-subscriptions.index');
                        Route::get('vendor-subscriptions/{id}', [VendorSubscriptionApiController::class, 'show'])
                            ->whereNumber('id')
                            ->name('marketplace.vendor-subscriptions.show');

                        Route::get('settings', [MarketplaceSettingsApiController::class, 'show'])
                            ->name('marketplace.settings.show');
                        Route::get('unverified-vendors', [UnverifiedVendorApiController::class, 'index'])
                            ->name('marketplace.unverified-vendors.index');
                        Route::get('revenues', [RevenueApiController::class, 'index'])
                            ->name('marketplace.revenues.index');
                        Route::get('stores/{storeId}/revenues', [RevenueApiController::class, 'forStore'])
                            ->whereNumber('storeId')
                            ->name('marketplace.stores.revenues.index');
                        Route::get('messages', [MessageApiController::class, 'index'])
                            ->name('marketplace.messages.index');
                        Route::get('messages/{id}', [MessageApiController::class, 'show'])
                            ->whereNumber('id')
                            ->name('marketplace.messages.show');
                    });

                Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
                    ->group(function (): void {
                        Route::post('subscription-plans', [SubscriptionPlanApiController::class, 'store'])
                            ->name('marketplace.subscription-plans.store');
                        Route::patch('subscription-plans/{id}', [SubscriptionPlanApiController::class, 'update'])
                            ->whereNumber('id')
                            ->name('marketplace.subscription-plans.update');
                        Route::delete('subscription-plans/{id}', [SubscriptionPlanApiController::class, 'destroy'])
                            ->whereNumber('id')
                            ->name('marketplace.subscription-plans.destroy');

                        Route::post('vendor-subscriptions', [VendorSubscriptionApiController::class, 'store'])
                            ->name('marketplace.vendor-subscriptions.store');
                        Route::post('vendor-subscriptions/{id}/approve', [VendorSubscriptionApiController::class, 'approve'])
                            ->whereNumber('id')
                            ->name('marketplace.vendor-subscriptions.approve');
                        Route::post('vendor-subscriptions/{id}/reject', [VendorSubscriptionApiController::class, 'reject'])
                            ->whereNumber('id')
                            ->name('marketplace.vendor-subscriptions.reject');
                        Route::post('vendor-subscriptions/{id}/extend', [VendorSubscriptionApiController::class, 'extend'])
                            ->whereNumber('id')
                            ->name('marketplace.vendor-subscriptions.extend');
                        Route::post('vendor-subscriptions/{id}/cancel', [VendorSubscriptionApiController::class, 'cancel'])
                            ->whereNumber('id')
                            ->name('marketplace.vendor-subscriptions.cancel');

                        Route::patch('settings', [MarketplaceSettingsApiController::class, 'update'])
                            ->name('marketplace.settings.update');

                        Route::post('stores/{storeId}/verify', [StoreVerificationApiController::class, 'verify'])
                            ->whereNumber('storeId')
                            ->name('marketplace.stores.verify');
                        Route::post('stores/{storeId}/unverify', [StoreVerificationApiController::class, 'unverify'])
                            ->whereNumber('storeId')
                            ->name('marketplace.stores.unverify');

                        Route::post('unverified-vendors/{id}/approve', [UnverifiedVendorApiController::class, 'approveVendor'])
                            ->whereNumber('id')
                            ->name('marketplace.unverified-vendors.approve');
                        Route::post('unverified-vendors/{id}/reject', [UnverifiedVendorApiController::class, 'rejectVendor'])
                            ->whereNumber('id')
                            ->name('marketplace.unverified-vendors.reject');

                        Route::post('stores/{storeId}/revenues', [RevenueApiController::class, 'store'])
                            ->whereNumber('storeId')
                            ->name('marketplace.stores.revenues.store');

                        Route::delete('messages/{id}', [MessageApiController::class, 'destroy'])
                            ->whereNumber('id')
                            ->name('marketplace.messages.destroy');
                    });
            });
        }
    });
