<?php

namespace Botble\Rfq\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\DashboardMenuItem;
use Botble\Base\Supports\Helper;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Marketplace\Models\Store;
use Botble\Rfq\Commands\TestDeepSeekCleaning;
use Botble\Rfq\Facades\RfqHelper;
use Botble\Rfq\Models\Rfq;
use Botble\Rfq\Models\RfqQuote;
use Botble\Rfq\Services\AiFormGeneratorService;
use Botble\Rfq\Services\SmartRfqImporter;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Support\ServiceProvider;

class RfqServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        $this->app->singleton(AiFormGeneratorService::class, function () {
            return new AiFormGeneratorService;
        });

        $this->app->singleton(SmartRfqImporter::class, function () {
            return new SmartRfqImporter;
        });

        Helper::autoload(__DIR__.'/../../helpers');

        AliasLoader::getInstance()->alias('RfqHelper', RfqHelper::class);
    }

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/rfq')
            ->loadAndPublishConfigurations(['permissions', 'general'])
            ->loadMigrations()
            ->loadAndPublishTranslations()
            ->loadAndPublishViews()
            ->loadRoutes(['web', 'api']);

        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                TestDeepSeekCleaning::class,
            ]);
        }

        DashboardMenu::default()->beforeRetrieving(function (): void {
            // Check if RFQ should be shown in menu
            if (setting('rfq_show_in_menu', true)) {
                DashboardMenu::make()
                    ->registerItem(
                        DashboardMenuItem::make()
                            ->id('cms-plugins-rfq')
                            ->priority(7)
                            ->name('plugins/rfq::rfq.name')
                            ->icon('ti ti-file-invoice')
                            ->route('rfq.index')
                            ->permissions(['rfq.index'])
                    )
                    ->registerItem(
                        DashboardMenuItem::make()
                            ->id('cms-plugins-rfq-list')
                            ->priority(1)
                            ->parentId('cms-plugins-rfq')
                            ->name('plugins/rfq::rfq.all_rfqs')
                            ->route('rfq.index')
                            ->permissions(['rfq.index'])
                    )
                    ->registerItem(
                        DashboardMenuItem::make()
                            ->id('cms-plugins-rfq-settings')
                            ->priority(2)
                            ->parentId('cms-plugins-rfq')
                            ->name('plugins/rfq::rfq.settings.menu')
                            ->route('rfq.settings')
                            ->permissions(['rfq.settings'])
                    );
            }
        });

        // Add RFQ relationships to Customer
        Customer::resolveRelationUsing('rfqs', function ($customer) {
            return $customer->hasMany(Rfq::class, 'customer_id');
        });

        // Add quote relationships to Store
        Store::resolveRelationUsing('rfqQuotes', function ($store) {
            return $store->hasMany(RfqQuote::class, 'store_id');
        });

        // Add RFQ relationships to ProductCategory
        ProductCategory::resolveRelationUsing('rfqs', function ($category) {
            return $category->hasMany(Rfq::class, 'category_id');
        });
    }
}
