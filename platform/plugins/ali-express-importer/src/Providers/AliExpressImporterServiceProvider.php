<?php

namespace Botble\AliExpressImporter\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\Helper;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AliExpressImporterServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/ali-express-importer')
            ->loadAndPublishConfigurations(['permissions'])
            ->loadMigrations()
            ->loadAndPublishTranslations()
            ->loadAndPublishViews()
            ->loadRoutes(['web']);

        Helper::autoload(__DIR__.'/../../helpers');

        Event::listen(RouteMatched::class, function () {
            DashboardMenu::make()
                ->registerItem([
                    'id' => 'cms-plugins-ali-express-importer',
                    'priority' => 7,
                    'parent_id' => null,
                    'name' => 'plugins/ali-express-importer::ali-express-importer.menu_name',
                    'icon' => 'ti ti-download',
                    'url' => route('ali-express-importer.index'),
                    'permissions' => ['ali-express-importer.index'],
                ]);
        });
    }
}
