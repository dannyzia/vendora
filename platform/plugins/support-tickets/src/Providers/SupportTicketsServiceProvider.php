<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Facades\PanelSectionManager;
use Botble\Base\PanelSections\PanelSectionItem;
use Botble\Base\Supports\DashboardMenuItem;
use Botble\Base\Supports\ServiceProvider;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\Setting\PanelSections\SettingOthersPanelSection;
use Illuminate\Support\Facades\Route;

class SupportTicketsServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/support-tickets')
            ->loadAndPublishConfigurations(['general', 'permissions'])
            ->loadRoutes(['web'])
            ->loadAndPublishViews()
            ->loadAndPublishTranslations()
            ->loadMigrations();

        PanelSectionManager::default()->beforeRendering(function (): void {
            PanelSectionManager::registerItem(
                SettingOthersPanelSection::class,
                fn () => PanelSectionItem::make('support-tickets-settings')
                    ->setTitle(trans('plugins/support-tickets::settings.menu_name'))
                    ->withIcon('ti ti-adjustments-horizontal')
                    ->withPriority(178)
                    ->withDescription(trans('plugins/support-tickets::settings.menu_description'))
                    ->withUrl(route('st-tickets.settings.index'))
                    ->withPermissions(['st-settings.manage'])
            );
        });

        DashboardMenu::default()->beforeRetrieving(function (): void {
            DashboardMenu::make()->registerItem(
                DashboardMenuItem::make()
                    ->id('cms-plugins-support-tickets-list')
                    ->priority(118)
                    ->name('plugins/support-tickets::ticket.menu')
                    ->icon('ti ti-ticket')
                    ->route('st-tickets.index')
            );
        });

        DashboardMenu::for('member')->beforeRetrieving(function (): void {
            if (Route::has('public.member.support-tickets.index')) {
                DashboardMenu::make()->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-member-support-tickets')
                        ->priority(18)
                        ->name('plugins/support-tickets::ticket.member_menu')
                        ->url(fn () => route('public.member.support-tickets.index'))
                        ->icon('ti ti-ticket')
                );
            }
        });
    }
}
