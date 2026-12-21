<?php

namespace Botble\InvoicePayment\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\DashboardMenuItem;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Illuminate\Support\ServiceProvider;

class InvoicePaymentServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function boot(): void
    {
        $this->setNamespace('plugins/invoice-payment')
            ->loadAndPublishTranslations()
            ->loadAndPublishViews()
            ->loadRoutes()
            ->loadMigrations()
            ->publishAssets();

        // Register member menu items early to ensure they're available
        if (is_plugin_active('member')) {
            DashboardMenu::for('member')->beforeRetrieving(function (): void {
                DashboardMenu::make()
                    ->registerItem(
                        DashboardMenuItem::make()
                            ->id('cms-member-invoices')
                            ->priority(25)
                            ->name(trans('plugins/invoice-payment::invoice-payment.my_invoices'))
                            ->icon('ti ti-file-invoice')
                            ->url(fn () => route('public.member.invoices.index'))
                    );
            });
        }

        DashboardMenu::default()->beforeRetrieving(function (): void {
            DashboardMenu::make()
                ->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-invoice-payment')
                        ->priority(200)
                        ->name(trans('plugins/invoice-payment::invoice-payment.name'))
                        ->icon('ti ti-file-invoice')
                )
                ->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-invoice-payment-dashboard')
                        ->parentId('cms-plugins-invoice-payment')
                        ->priority(5)
                        ->name(trans('plugins/invoice-payment::invoice-payment.dashboard'))
                        ->icon('ti ti-dashboard')
                        ->route('invoice-payment.dashboard')
                )
                ->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-invoice-payment-list')
                        ->parentId('cms-plugins-invoice-payment')
                        ->priority(10)
                        ->name(trans('plugins/invoice-payment::invoice-payment.invoices'))
                        ->icon('ti ti-list')
                        ->route('invoice-payment.index')
                )
                ->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-invoice-payment-create')
                        ->parentId('cms-plugins-invoice-payment')
                        ->priority(20)
                        ->name(trans('plugins/invoice-payment::invoice-payment.create'))
                        ->icon('ti ti-plus')
                        ->route('invoice-payment.create')
                )
                ->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-invoice-payment-settings')
                        ->parentId('cms-plugins-invoice-payment')
                        ->priority(30)
                        ->name(trans('plugins/invoice-payment::invoice-payment.payment_settings'))
                        ->icon('ti ti-settings')
                        ->route('invoice-payment.settings')
                )
                ->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-invoice-payment-company')
                        ->parentId('cms-plugins-invoice-payment')
                        ->priority(40)
                        ->name(trans('plugins/invoice-payment::invoice-payment.company_settings'))
                        ->icon('ti ti-building')
                        ->route('invoice-payment.company-settings')
                );
        });

        $this->app->register(HookServiceProvider::class);
    }

    public function register(): void
    {
        $this->app->bind(
            \Botble\InvoicePayment\Repositories\Interfaces\InvoiceInterface::class,
            \Botble\InvoicePayment\Repositories\Eloquent\InvoiceRepository::class
        );
    }
}

