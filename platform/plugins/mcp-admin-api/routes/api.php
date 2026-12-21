<?php

use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpAdminApi\Http\Controllers\AdminHealthController;
use Botble\McpAdminApi\Http\Controllers\CurrencyController;
use Botble\McpAdminApi\Http\Controllers\CustomerAddressController;
use Botble\McpAdminApi\Http\Controllers\CustomerController;
use Botble\McpAdminApi\Http\Controllers\CustomerWriteController;
use Botble\McpAdminApi\Http\Controllers\DataSyncController;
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
use Botble\McpAdminApi\Http\Controllers\McpProtocolController;
use Botble\McpAdminApi\Http\Controllers\MediaController;
use Botble\McpAdminApi\Http\Controllers\NotificationController;
use Botble\McpAdminApi\Http\Controllers\Ops\AbandonedCartController;
use Botble\McpAdminApi\Http\Controllers\Ops\ContactFieldController;
use Botble\McpAdminApi\Http\Controllers\Ops\CouponCodeController;
use Botble\McpAdminApi\Http\Controllers\Ops\GlobalOptionController;
use Botble\McpAdminApi\Http\Controllers\Ops\IncompleteOrderController;
use Botble\McpAdminApi\Http\Controllers\Ops\OrderActionController;
use Botble\McpAdminApi\Http\Controllers\Ops\OrderReturnAdminController;
use Botble\McpAdminApi\Http\Controllers\Ops\ProductAttributeSetController;
use Botble\McpAdminApi\Http\Controllers\Ops\ProductLicenseCodeController;
use Botble\McpAdminApi\Http\Controllers\Ops\ProductVersionController;
use Botble\McpAdminApi\Http\Controllers\Ops\ShipmentAdminController;
use Botble\McpAdminApi\Http\Controllers\Ops\StoreLocatorAdminController;
use Botble\McpAdminApi\Http\Controllers\OrderController;
use Botble\McpAdminApi\Http\Controllers\OrderPaymentController;
use Botble\McpAdminApi\Http\Controllers\OrderWriteController;
use Botble\McpAdminApi\Http\Controllers\Panel\AccessAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\AuditLogAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\BackupAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\ContactAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\EmailTemplateAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\LanguageAdvancedAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\MarketplaceOpsAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\MediaAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\PaymentAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\PayPalPayoutAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\RequestQuoteAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\ShippoShipmentAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\SystemOpsAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\SystemSettingsAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\ThemeAdminController;
use Botble\McpAdminApi\Http\Controllers\Panel\TranslationAdminController;
use Botble\McpAdminApi\Http\Controllers\ProductController;
use Botble\McpAdminApi\Http\Controllers\ProductInventoryController;
use Botble\McpAdminApi\Http\Controllers\ProductPricingController;
use Botble\McpAdminApi\Http\Controllers\ProductVariationController;
use Botble\McpAdminApi\Http\Controllers\ProductWriteController;
use Botble\McpAdminApi\Http\Controllers\ReportController;
use Botble\McpAdminApi\Http\Controllers\ResourceController;
use Botble\McpAdminApi\Http\Controllers\Seo\SeoAuditController;
use Botble\McpAdminApi\Http\Controllers\Seo\SeoContentController;
use Botble\McpAdminApi\Http\Controllers\Seo\SeoMetadataController;
use Botble\McpAdminApi\Http\Controllers\Seo\SeoRedirectController;
use Botble\McpAdminApi\Http\Controllers\Seo\SeoTechnicalController;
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
use Botble\McpAdminApi\Http\Middleware\McpBearerChallenge;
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
        /*
         |----------------------------------------------------------------------
         | Data synchronisation, notifications, analytics check, panel operations
         |----------------------------------------------------------------------
         */
        Route::prefix('data-sync')
            ->as('data-sync.')
            ->middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])
            ->group(function (): void {
                Route::get('datasets', [DataSyncController::class, 'datasets'])->name('datasets');
                Route::post('export', [DataSyncController::class, 'export'])->name('export');
                Route::match(['GET', 'POST'], 'example', [DataSyncController::class, 'example'])->name('example');
                Route::post('upload', [DataSyncController::class, 'upload'])->name('upload');
                Route::post('validate', [DataSyncController::class, 'validateData'])->name('validate');
                Route::post('import', [DataSyncController::class, 'import'])->name('import');
                Route::post('shipping-rule-items/import', [DataSyncController::class, 'shippingRuleItemsImport'])
                    ->name('shipping-rule-items.import');
                Route::get('ali-express/logs', [DataSyncController::class, 'aliExpressLogs'])->name('ali-express.logs');
                Route::post('ali-express/preview', [DataSyncController::class, 'aliExpressPreview'])
                    ->name('ali-express.preview');
                Route::post('ali-express/import', [DataSyncController::class, 'aliExpressImport'])
                    ->name('ali-express.import');
                Route::get('wordpress/categories', [DataSyncController::class, 'wordpressCategories'])
                    ->name('wordpress.categories');
                Route::post('wordpress/import', [DataSyncController::class, 'wordpressImport'])
                    ->name('wordpress.import');
                Route::post('locations/remote-import', [DataSyncController::class, 'remoteLocationImport'])
                    ->name('locations.remote-import');
            });

        Route::prefix('notifications')
            ->as('notifications.')
            ->group(function (): void {
                Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-read'])->group(function (): void {
                    Route::get('', [NotificationController::class, 'index'])->name('index');
                    Route::get('count-unread', [NotificationController::class, 'countUnread'])->name('count-unread');
                });

                Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])->group(function (): void {
                    Route::post('{id}/read', [NotificationController::class, 'read'])
                        ->whereNumber('id')
                        ->name('read');
                    Route::post('read-all', [NotificationController::class, 'readAll'])->name('read-all');
                    Route::delete('{id}', [NotificationController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('destroy');
                    Route::delete('', [NotificationController::class, 'destroyAll'])->name('destroy-all');
                });
            });

        Route::prefix('reports')
            ->as('reports.')
            ->group(function (): void {
                Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-read'])->group(function (): void {
                    Route::get('ecommerce/dashboard', [ReportController::class, 'dashboardGeneral'])->name('ecommerce.dashboard');
                    Route::get('ecommerce/top-selling-products', [ReportController::class, 'topSellingProducts'])->name('ecommerce.top-selling-products');
                    Route::get('ecommerce/trending-products', [ReportController::class, 'trendingProducts'])->name('ecommerce.trending-products');
                    Route::get('ecommerce/recent-orders', [ReportController::class, 'recentOrders'])->name('ecommerce.recent-orders');
                    Route::get('ecommerce/widgets', [ReportController::class, 'widgets'])->name('ecommerce.widgets');
                    Route::get('blog', [ReportController::class, 'blog'])->name('blog');
                    Route::get('analytics/{report}', [ReportController::class, 'analytics'])->name('analytics');
                    Route::get('analytics/test-connection', [ReportController::class, 'testAnalyticsConnection'])->name('analytics.test-connection.get');
                });

                Route::middleware(['mcp.admin.ability', 'throttle:mcp-admin-write'])->group(function (): void {
                    Route::patch('ecommerce/widgets', [ReportController::class, 'saveWidgets'])->name('ecommerce.widgets.update');
                    Route::post('analytics/test-connection', [ReportController::class, 'testAnalyticsConnection'])->name('analytics.test-connection');
                });
            });

        Route::middleware(['mcp.admin.system', 'throttle:mcp-admin-write'])
            ->post('system/settings/email/test', [SettingsController::class, 'sendTestEmail'])
            ->name('system.settings.email.test');

        /*
         |----------------------------------------------------------------------
         | Panel operations (workstream D5)
         |----------------------------------------------------------------------
         |
         | Abandoned carts, contact fields, global options, incomplete orders,
         | order returns, the order toolbar, attribute sets, license codes,
         | product version bulk actions, shipments and store locators. The Botble
         | permission each one needs is checked inside its controller because it
         | differs by operation.
         |
         */
        Route::prefix('ops')
            ->as('ops.')
            ->group(function (): void {
                $opsRead = ['mcp.admin.ability', 'throttle:mcp-admin-read'];
                $opsWrite = ['mcp.admin.ability', 'throttle:mcp-admin-write'];
                $opsDelete = ['mcp.admin.ability', 'throttle:mcp-admin-write', 'mcp.admin.ability:mcp:delete'];

                Route::middleware($opsRead)->group(function (): void {
                    Route::get('contact-fields', [ContactFieldController::class, 'index'])->name('contact-fields.index');
                    Route::get('abandoned-carts', [AbandonedCartController::class, 'index'])->name('abandoned-carts.index');
                    Route::get('incomplete-orders', [IncompleteOrderController::class, 'index'])->name('incomplete-orders.index');
                    Route::get('incomplete-orders/{id}', [IncompleteOrderController::class, 'show'])
                        ->whereNumber('id')
                        ->name('incomplete-orders.show');
                    Route::get('global-options', [GlobalOptionController::class, 'index'])->name('global-options.index');
                    Route::get('global-options/{id}', [GlobalOptionController::class, 'show'])
                        ->whereNumber('id')
                        ->name('global-options.show');
                    Route::get('order-returns', [OrderReturnAdminController::class, 'index'])->name('order-returns.index');
                    Route::get('order-returns/{id}', [OrderReturnAdminController::class, 'show'])
                        ->whereNumber('id')
                        ->name('order-returns.show');
                    Route::get('orders/{id}/invoice', [OrderActionController::class, 'invoice'])
                        ->whereNumber('id')
                        ->name('orders.invoice');
                    Route::get('orders/{id}/proof', [OrderActionController::class, 'proof'])
                        ->whereNumber('id')
                        ->name('orders.proof');
                    Route::get('attribute-sets', [ProductAttributeSetController::class, 'index'])
                        ->name('attribute-sets.index');
                    Route::get('attribute-sets/{id}', [ProductAttributeSetController::class, 'show'])
                        ->whereNumber('id')
                        ->name('attribute-sets.show');
                    Route::get('products/{productId}/license-codes', [ProductLicenseCodeController::class, 'index'])
                        ->whereNumber('productId')
                        ->name('products.license-codes.index');
                    Route::get('shipments', [ShipmentAdminController::class, 'index'])->name('shipments.index');
                    Route::get('shipments/{id}', [ShipmentAdminController::class, 'show'])
                        ->whereNumber('id')
                        ->name('shipments.show');
                    Route::get('store-locators', [StoreLocatorAdminController::class, 'index'])
                        ->name('store-locators.index');
                });

                Route::middleware($opsWrite)->group(function (): void {
                    Route::post('contact-fields', [ContactFieldController::class, 'store'])->name('contact-fields.store');
                    Route::patch('contact-fields/{id}', [ContactFieldController::class, 'update'])
                        ->whereNumber('id')
                        ->name('contact-fields.update');
                    Route::post('coupons/generate', [CouponCodeController::class, 'generate'])->name('coupons.generate');
                    Route::post('incomplete-orders/{id}/mark-completed', [IncompleteOrderController::class, 'markCompleted'])
                        ->whereNumber('id')
                        ->name('incomplete-orders.mark-completed');
                    Route::post('incomplete-orders/{id}/send-recover-email', [IncompleteOrderController::class, 'sendRecoverEmail'])
                        ->whereNumber('id')
                        ->name('incomplete-orders.send-recover-email');
                    Route::post('global-options', [GlobalOptionController::class, 'store'])->name('global-options.store');
                    Route::patch('global-options/{id}', [GlobalOptionController::class, 'update'])
                        ->whereNumber('id')
                        ->name('global-options.update');
                    Route::patch('order-returns/{id}', [OrderReturnAdminController::class, 'update'])
                        ->whereNumber('id')
                        ->name('order-returns.update');
                    Route::post('orders/{id}/generate-invoice', [OrderActionController::class, 'generateInvoice'])
                        ->whereNumber('id')
                        ->name('orders.generate-invoice');
                    Route::post('orders/{id}/send-confirmation-email', [OrderActionController::class, 'sendConfirmationEmail'])
                        ->whereNumber('id')
                        ->name('orders.send-confirmation-email');
                    Route::match(['POST', 'PATCH'], 'order-addresses/{id}', [OrderActionController::class, 'updateShippingAddress'])
                        ->whereNumber('id')
                        ->name('order-addresses.update');
                    Route::match(['POST', 'PATCH'], 'order-tax-information/{id}', [OrderActionController::class, 'updateTaxInformation'])
                        ->whereNumber('id')
                        ->name('order-tax-information.update');
                    Route::post('attribute-sets', [ProductAttributeSetController::class, 'store'])
                        ->name('attribute-sets.store');
                    Route::patch('attribute-sets/{id}', [ProductAttributeSetController::class, 'update'])
                        ->whereNumber('id')
                        ->name('attribute-sets.update');
                    Route::post('products/{productId}/license-codes', [ProductLicenseCodeController::class, 'store'])
                        ->whereNumber('productId')
                        ->name('products.license-codes.store');
                    Route::patch('products/{productId}/license-codes/{codeId}', [ProductLicenseCodeController::class, 'update'])
                        ->whereNumber('productId')
                        ->whereNumber('codeId')
                        ->name('products.license-codes.update');
                    Route::post('products/{productId}/license-codes/bulk-generate', [ProductLicenseCodeController::class, 'bulkGenerate'])
                        ->whereNumber('productId')
                        ->name('products.license-codes.bulk-generate');
                    Route::post('products/{productId}/license-codes/bulk-delete', [ProductLicenseCodeController::class, 'bulkDelete'])
                        ->whereNumber('productId')
                        ->name('products.license-codes.bulk-delete');
                    Route::post('products/{productId}/versions/generate', [ProductVersionController::class, 'generateAll'])
                        ->whereNumber('productId')
                        ->name('products.versions.generate');
                    Route::post('products/{productId}/versions/delete-many', [ProductVersionController::class, 'deleteMany'])
                        ->whereNumber('productId')
                        ->name('products.versions.delete-many');
                    Route::post('products/{productId}/attributes', [ProductVersionController::class, 'addAttribute'])
                        ->whereNumber('productId')
                        ->name('products.attributes.store');
                    Route::patch('products/{productId}/attribute-sets', [ProductVersionController::class, 'setRelatedAttributes'])
                        ->whereNumber('productId')
                        ->name('products.attribute-sets.update');
                    Route::post('products/{productId}/approve', [ProductVersionController::class, 'approve'])
                        ->whereNumber('productId')
                        ->name('products.approve');
                    Route::post('products/inline', [ProductVersionController::class, 'createInline'])
                        ->name('products.inline');
                    Route::patch('shipments/{id}', [ShipmentAdminController::class, 'update'])
                        ->whereNumber('id')
                        ->name('shipments.update');
                    Route::post('shipments/{id}/status', [ShipmentAdminController::class, 'updateStatus'])
                        ->whereNumber('id')
                        ->name('shipments.status');
                    Route::post('shipments/{id}/cod-status', [ShipmentAdminController::class, 'updateCodStatus'])
                        ->whereNumber('id')
                        ->name('shipments.cod-status');
                    Route::post('store-locators', [StoreLocatorAdminController::class, 'store'])
                        ->name('store-locators.store');
                    Route::patch('store-locators/{id}', [StoreLocatorAdminController::class, 'update'])
                        ->whereNumber('id')
                        ->name('store-locators.update');
                    Route::post('store-locators/primary', [StoreLocatorAdminController::class, 'updatePrimary'])
                        ->name('store-locators.primary');
                });

                Route::middleware($opsDelete)->group(function (): void {
                    Route::delete('abandoned-carts/{identifier}/{instance}', [AbandonedCartController::class, 'destroy'])
                        ->name('abandoned-carts.destroy');
                    Route::delete('contact-fields/{id}', [ContactFieldController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('contact-fields.destroy');
                    Route::delete('global-options/{id}', [GlobalOptionController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('global-options.destroy');
                    Route::delete('order-returns/{id}', [OrderReturnAdminController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('order-returns.destroy');
                    Route::delete('orders/{id}', [OrderActionController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('orders.destroy');
                    Route::delete('attribute-sets/{id}', [ProductAttributeSetController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('attribute-sets.destroy');
                    Route::delete('products/{productId}/license-codes/{codeId}', [ProductLicenseCodeController::class, 'destroy'])
                        ->whereNumber('productId')
                        ->whereNumber('codeId')
                        ->name('products.license-codes.destroy');
                    Route::delete('shipments/{id}', [ShipmentAdminController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('shipments.destroy');
                    Route::delete('store-locators/{id}', [StoreLocatorAdminController::class, 'destroy'])
                        ->whereNumber('id')
                        ->name('store-locators.destroy');
                });
            });
        /*
         |----------------------------------------------------------------------
         | Panel parity (workstreams D3 and D6 to D9)
         |----------------------------------------------------------------------
         |
         | One route per panel screen action the earlier workstreams had not
         | reached. Platform-wide actions require the dedicated mcp:system
         | ability, so a catalog token cannot change settings, themes, locales,
         | roles or backups.
         |
         */
        Route::prefix('panel')
            ->as('panel.')
            ->group(function (): void {
                $panelRead = ['throttle:mcp-admin-read'];
                $panelWrite = ['throttle:mcp-admin-write'];
                $panelSystemRead = ['mcp.admin.system', 'throttle:mcp-admin-read'];
                $panelSystemWrite = ['mcp.admin.system', 'throttle:mcp-admin-write'];
                $panelAdmin = ['mcp.admin.ability'];
                $panelDelete = ['mcp.admin.ability', 'throttle:mcp-admin-write', 'mcp.admin.ability:mcp:delete'];
                $panelSystemDelete = ['mcp.admin.system', 'throttle:mcp-admin-write', 'mcp.admin.ability:mcp:delete'];

                // D3 - Shippo shipment screens.
                Route::middleware(array_merge($panelAdmin, $panelRead))->group(function (): void {
                    Route::get('shipments/shippo/{id}', [ShippoShipmentAdminController::class, 'show'])->whereNumber('id')->name('shippo.show');
                    Route::get('shipments/shippo/{id}/rates', [ShippoShipmentAdminController::class, 'rates'])->whereNumber('id')->name('shippo.rates');
                    Route::get('shipments/shippo/logs/{file}', [ShippoShipmentAdminController::class, 'viewLog'])->where('file', '[A-Za-z0-9._-]+')->name('shippo.logs.show');
                });

                Route::middleware(array_merge($panelAdmin, $panelWrite))->group(function (): void {
                    Route::post('shipments/shippo/{id}/update-rate', [ShippoShipmentAdminController::class, 'updateRate'])->whereNumber('id')->name('shippo.rate.update');
                    Route::post('shipments/shippo/{id}/transactions', [ShippoShipmentAdminController::class, 'createTransaction'])->whereNumber('id')->name('shippo.transactions.create');
                    Route::post('shipments/shippo/settings', [ShippoShipmentAdminController::class, 'updateSettings'])->name('shippo.settings.update');
                });

                // D6 - system settings, email templates, backups, cleanup.
                Route::middleware($panelSystemRead)->group(function (): void {
                    Route::get('system/check-update', [SystemOpsAdminController::class, 'checkUpdate'])->name('system.check-update');
                    Route::get('settings/email-templates', [EmailTemplateAdminController::class, 'index'])->name('settings.email-templates.index');
                    Route::get('system/backups/{folder}/database', [BackupAdminController::class, 'downloadDatabase'])->where('folder', '[0-9-]+')->name('backups.download.database');
                    Route::get('system/backups/{folder}/uploads', [BackupAdminController::class, 'downloadUploads'])->where('folder', '[0-9-]+')->name('backups.download.uploads');
                });

                Route::middleware($panelSystemWrite)->group(function (): void {
                    Route::match(['PUT', 'PATCH'], 'settings/cache', [SystemSettingsAdminController::class, 'clearCache'])->name('settings.cache.update');
                    Route::match(['PUT', 'PATCH'], 'settings/email-templates', [EmailTemplateAdminController::class, 'updateSettings'])->name('settings.email-templates.update-settings');
                    Route::match(['PUT', 'PATCH'], 'settings/email-templates/{type}/{module}/{template}', [EmailTemplateAdminController::class, 'update'])->name('settings.email-templates.update');
                    Route::post('settings/email-templates/{type}/{module}/{template}/restore', [EmailTemplateAdminController::class, 'restore'])->name('settings.email-templates.restore');
                    Route::post('settings/email-templates/{type}/{module}/{template}/status', [EmailTemplateAdminController::class, 'status'])->name('settings.email-templates.status');
                    Route::match(['PUT', 'PATCH'], 'settings/optimize', [SystemSettingsAdminController::class, 'updateOptimize'])->name('settings.optimize.update');
                    Route::match(['PUT', 'PATCH'], 'settings/permalink', [SystemSettingsAdminController::class, 'updatePermalink'])->name('settings.permalink.update');
                    Route::match(['PUT', 'PATCH'], 'settings/sitemap', [SystemSettingsAdminController::class, 'updateSitemap'])->name('settings.sitemap.update');
                    Route::post('settings/sitemap/create-key-file', [SystemSettingsAdminController::class, 'createSitemapKeyFile'])->name('settings.sitemap.create-key-file');
                    Route::post('settings/sitemap/generate-key', [SystemSettingsAdminController::class, 'generateSitemapKey'])->name('settings.sitemap.generate-key');
                    Route::post('settings/sitemap/submit', [SystemSettingsAdminController::class, 'submitSitemap'])->name('settings.sitemap.submit');
                    Route::post('system/cleanup', [SystemOpsAdminController::class, 'cleanup'])->name('system.cleanup');
                    Route::post('ecommerce/settings/webhook/test', [SystemOpsAdminController::class, 'testWebhook'])->name('ecommerce.settings.webhook.test');
                });

                // D7 - payments and PayPal payouts.
                Route::middleware(array_merge($panelAdmin, $panelRead))->group(function (): void {
                    Route::get('payments/logs', [PaymentAdminController::class, 'logs'])->name('payments.logs.index');
                    Route::get('payments/logs/{id}', [PaymentAdminController::class, 'showLog'])->whereNumber('id')->name('payments.logs.show');
                    Route::get('payments/transactions', [PaymentAdminController::class, 'transactions'])->name('payments.transactions.index');
                    Route::get('payments/transactions/{id}', [PaymentAdminController::class, 'showTransaction'])->whereNumber('id')->name('payments.transactions.show');
                    Route::get('payments/transactions/{id}/refund-detail/{refundId}', [PaymentAdminController::class, 'refundDetail'])->whereNumber('id')->name('payments.transactions.refund-detail');
                    Route::get('paypal-payout/{batchId}', [PayPalPayoutAdminController::class, 'retrieve'])->name('paypal-payout.retrieve');
                });

                Route::middleware(array_merge($panelAdmin, $panelWrite))->group(function (): void {
                    Route::match(['PUT', 'PATCH'], 'payments/transactions/{id}', [PaymentAdminController::class, 'updateTransaction'])->whereNumber('id')->name('payments.transactions.update');
                    Route::post('payments/methods/sort-order', [PaymentAdminController::class, 'updateSortOrder'])->name('payments.methods.sort-order');
                    Route::post('payments/methods/update-status', [PaymentAdminController::class, 'updateMethodStatus'])->name('payments.methods.update-status');
                    Route::post('paypal-payout/{withdrawalId}', [PayPalPayoutAdminController::class, 'make'])->name('paypal-payout.make');
                });

                Route::middleware($panelDelete)->group(function (): void {
                    Route::delete('payments/logs/{id}', [PaymentAdminController::class, 'destroyLog'])->whereNumber('id')->name('payments.logs.destroy');
                    Route::delete('payments/transactions/{id}', [PaymentAdminController::class, 'destroyTransaction'])->whereNumber('id')->name('payments.transactions.destroy');
                });

                // D8 - media, themes, locales and per-language content.
                Route::middleware(array_merge($panelAdmin, $panelRead))->group(function (): void {
                    Route::get('media/folder-permissions/users', [MediaAdminController::class, 'permissionUsers'])->name('media.folder-permissions.users');
                    Route::get('media/folder-permissions/{folder}', [MediaAdminController::class, 'folderPermissions'])->whereNumber('folder')->name('media.folder-permissions.index');
                });

                Route::middleware(array_merge($panelAdmin, $panelWrite))->group(function (): void {
                    Route::post('media/files/upload', [MediaAdminController::class, 'upload'])->name('media.files.upload');
                    Route::post('media/files/upload-from-editor', [MediaAdminController::class, 'uploadFromEditor'])->name('media.files.upload-from-editor');
                    Route::post('media/files/download-url', [MediaAdminController::class, 'downloadUrl'])->name('media.files.download-url');
                    Route::post('media/download', [MediaAdminController::class, 'download'])->name('media.download');
                    Route::post('media/folders/create', [MediaAdminController::class, 'createFolder'])->name('media.folders.create');
                    Route::post('media/global-actions', [MediaAdminController::class, 'globalActions'])->name('media.global-actions');
                    Route::post('media/folder-permissions/{folder}', [MediaAdminController::class, 'grantFolderPermission'])->whereNumber('folder')->name('media.folder-permissions.store');
                    Route::post('language-advanced/{id}', [LanguageAdvancedAdminController::class, 'save'])->whereNumber('id')->name('language-advanced.save');
                });

                Route::delete('media/folder-permissions/{folder}/{user}', [MediaAdminController::class, 'revokeFolderPermission'])
                    ->whereNumber('folder')->whereNumber('user')
                    ->middleware($panelDelete)
                    ->name('media.folder-permissions.destroy');

                Route::middleware($panelSystemRead)->group(function (): void {
                    Route::get('theme/all', [ThemeAdminController::class, 'index'])->name('theme.index');
                    Route::get('theme/robots-txt', [ThemeAdminController::class, 'robotsTxt'])->name('theme.robots-txt');
                    Route::get('translations/locales', [TranslationAdminController::class, 'locales'])->name('translations.locales');
                    Route::get('translations/locales/{locale}/download', [TranslationAdminController::class, 'downloadLocale'])->where('locale', '[A-Za-z0-9_-]+')->name('translations.locales.download');
                    Route::get('translations/theme', [TranslationAdminController::class, 'themeTranslations'])->name('translations.theme-translations');
                });

                Route::middleware($panelSystemWrite)->group(function (): void {
                    Route::post('theme/active', [ThemeAdminController::class, 'activate'])->name('theme.active');
                    Route::post('theme/remove', [ThemeAdminController::class, 'remove'])->name('theme.remove');
                    Route::post('theme/robots-txt', [ThemeAdminController::class, 'updateRobotsTxt'])->name('theme.robots-txt.post');
                    Route::post('translations/edit', [TranslationAdminController::class, 'updateString'])->name('translations.edit');
                    Route::post('translations/locales', [TranslationAdminController::class, 'storeLocale'])->name('translations.locales.store');
                    Route::post('translations/theme', [TranslationAdminController::class, 'updateThemeTranslations'])->name('translations.theme-translations.post');
                    Route::post('translations/theme/re-import', [TranslationAdminController::class, 'reimportThemeTranslations'])->name('translations.theme-translations.re-import');
                    Route::post('roles/assign', [AccessAdminController::class, 'assignRole'])->name('roles.assign');
                    Route::post('simple-sliders/sorting', [AccessAdminController::class, 'sortSlides'])->name('simple-sliders.sorting');
                    Route::delete('translations/locales/{locale}', [TranslationAdminController::class, 'destroyLocale'])->where('locale', '[A-Za-z0-9_-]+')->name('translations.locales.destroy');
                });

                // D9 - audit log, contact replies, marketplace paperwork, quotes.
                Route::middleware($panelSystemRead)->group(function (): void {
                    Route::get('request-quotes', [RequestQuoteAdminController::class, 'index'])->name('request-quotes.index');
                    Route::get('request-quotes/{quote}', [RequestQuoteAdminController::class, 'show'])->whereNumber('quote')->name('request-quotes.show');
                    Route::get('rfq', [RequestQuoteAdminController::class, 'rfqIndex'])->name('rfq.index');
                    Route::get('rfq/quotes', [RequestQuoteAdminController::class, 'rfqQuotes'])->name('rfq.quotes.index');
                });

                Route::middleware($panelSystemWrite)->group(function (): void {
                    Route::match(['PUT', 'PATCH'], 'request-quotes/{quote}/notes', [RequestQuoteAdminController::class, 'updateNotes'])->whereNumber('quote')->name('request-quotes.update-notes');
                    Route::match(['PUT', 'PATCH'], 'request-quotes/{quote}/status', [RequestQuoteAdminController::class, 'updateStatus'])->whereNumber('quote')->name('request-quotes.update-status');
                    Route::post('contacts/{contact}/reply', [ContactAdminController::class, 'reply'])->whereNumber('contact')->name('contacts.reply');
                    Route::post('marketplaces/stores/{store}/payout-info', [MarketplaceOpsAdminController::class, 'updatePayoutInfo'])->whereNumber('store')->name('marketplaces.stores.payout-info');
                    Route::post('marketplaces/stores/{store}/tax-info', [MarketplaceOpsAdminController::class, 'updateTaxInfo'])->whereNumber('store')->name('marketplaces.stores.tax-info');
                    Route::get('marketplaces/vendor-subscriptions/invoices/{invoice}', [MarketplaceOpsAdminController::class, 'subscriptionInvoice'])->whereNumber('invoice')->name('marketplaces.vendor-subscriptions.invoices.download');
                    Route::get('marketplaces/withdrawals/{withdrawal}/invoice', [MarketplaceOpsAdminController::class, 'withdrawalInvoice'])->whereNumber('withdrawal')->name('marketplaces.withdrawals.invoice');
                });

                Route::middleware($panelSystemDelete)->group(function (): void {
                    Route::delete('audit-logs/{auditLog}', [AuditLogAdminController::class, 'destroy'])->whereNumber('auditLog')->name('audit-logs.destroy');
                    Route::delete('audit-logs', [AuditLogAdminController::class, 'destroyAll'])->name('audit-logs.destroy-all');
                    Route::delete('request-quotes/{quote}', [RequestQuoteAdminController::class, 'destroy'])->whereNumber('quote')->name('request-quotes.destroy');
                    Route::delete('marketplaces/vendor-subscriptions/{subscription}', [MarketplaceOpsAdminController::class, 'destroySubscription'])->whereNumber('subscription')->name('marketplaces.vendor-subscriptions.destroy');
                    Route::delete('marketplaces/withdrawals/{withdrawal}', [MarketplaceOpsAdminController::class, 'destroyWithdrawal'])->whereNumber('withdrawal')->name('marketplaces.withdrawals.destroy');
                });
            });

        /*
         |----------------------------------------------------------------------
         | SEO
         |----------------------------------------------------------------------
         |
         | Metadata, audits, structured-data inspection, robots/sitemap, the
         | url-redirector table and page/post drafts. The Botble permission each
         | call needs depends on the target or the action, so it is checked inside
         | the controllers, like products and stores.
         |
         */
        Route::prefix('seo')
            ->as('seo.')
            ->group(function (): void {
                $seoRead = ['mcp.admin.ability', 'throttle:mcp-admin-read'];
                $seoWrite = ['mcp.admin.ability', 'throttle:mcp-admin-write'];

                Route::middleware($seoRead)->group(function (): void {
                    Route::get('targets', [SeoMetadataController::class, 'targets'])->name('targets');
                    Route::get('audit', [SeoAuditController::class, 'site'])->name('audit.site');
                    Route::get('technical', [SeoTechnicalController::class, 'show'])->name('technical.show');
                    Route::get('redirects', [SeoRedirectController::class, 'index'])->name('redirects.index');

                    Route::get('metadata/{target}/{id}', [SeoMetadataController::class, 'show'])
                        ->where('target', '[a-z0-9_-]+')
                        ->whereNumber('id')
                        ->name('metadata.show');
                    Route::get('audit/{target}/{id}', [SeoAuditController::class, 'resource'])
                        ->where('target', '[a-z0-9_-]+')
                        ->whereNumber('id')
                        ->name('audit.resource');
                    Route::get('structured-data/{target}/{id}', [SeoAuditController::class, 'structuredData'])
                        ->where('target', '[a-z0-9_-]+')
                        ->whereNumber('id')
                        ->name('structured-data.show');
                });

                Route::middleware($seoWrite)->group(function (): void {
                    Route::patch('metadata/{target}/{id}', [SeoMetadataController::class, 'update'])
                        ->where('target', '[a-z0-9_-]+')
                        ->whereNumber('id')
                        ->name('metadata.update');
                    Route::patch('metadata/{target}', [SeoMetadataController::class, 'bulk'])
                        ->where('target', '[a-z0-9_-]+')
                        ->name('metadata.bulk');

                    Route::post('content/{target}', [SeoContentController::class, 'store'])
                        ->where('target', '[a-z0-9_-]+')
                        ->name('content.store');
                    Route::post('content/{target}/{id}/publish', [SeoContentController::class, 'publish'])
                        ->where('target', '[a-z0-9_-]+')
                        ->whereNumber('id')
                        ->name('content.publish');

                    Route::post('technical/robots-txt', [SeoTechnicalController::class, 'updateRobots'])
                        ->name('technical.robots-txt');
                    Route::patch('technical/sitemap', [SeoTechnicalController::class, 'updateSitemap'])
                        ->name('technical.sitemap');

                    Route::post('redirects', [SeoRedirectController::class, 'store'])->name('redirects.store');
                    Route::patch('redirects/{id}', [SeoRedirectController::class, 'update'])
                        ->whereNumber('id')
                        ->name('redirects.update');
                });

                Route::middleware([...$seoWrite, 'mcp.admin.ability:mcp:delete'])
                    ->delete('redirects/{id}', [SeoRedirectController::class, 'destroy'])
                    ->whereNumber('id')
                    ->name('redirects.destroy');
            });
    });

/*
 |--------------------------------------------------------------------------
 | Model Context Protocol endpoint (remote connectors)
 |--------------------------------------------------------------------------
 |
 | This is the URL ChatGPT, Claude and Gemini connect to. It sits outside the
 | authenticated group above because an OAuth connector probes it without a
 | token first: McpBearerChallenge answers that probe with the 401 and the
 | WWW-Authenticate header the MCP authorization spec requires, and
 | auth:sanctum then validates the OAuth access token on every real call.
 |
 | The protocol controller dispatches tools/call back into the routes above
 | with the caller's own token, so abilities, Botble permissions, dry-run,
 | idempotency, audit and throttling are the ones those routes already enforce.
 |
 */
Route::prefix('api/v1/admin-mcp')
    ->middleware([
        ForceJsonResponse::class,
        McpBearerChallenge::class,
        'auth:sanctum',
        EnsureAdminSanctumUser::class,
    ])
    ->post('mcp', McpProtocolController::class)
    ->name('mcp-admin-api.mcp');
