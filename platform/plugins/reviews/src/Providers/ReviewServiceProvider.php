<?php

namespace Botble\Reviews\Providers;

use Botble\Base\Supports\ServiceProvider;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Illuminate\Support\Facades\Event;
use Illuminate\Routing\Events\RouteMatched;

class ReviewServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/reviews')
            ->loadHelpers()
            ->loadAndPublishConfigurations(['permissions'])
            ->loadRoutes()
            ->loadAndPublishViews()
            ->loadAndPublishTranslations()
            ->loadMigrations();

        $this->app->register(HookServiceProvider::class);

        \Botble\Base\Facades\DashboardMenu::default()->beforeRetrieving(function () {
            \Botble\Base\Facades\DashboardMenu::make()
                ->registerItem([
                    'id' => 'cms-plugins-reviews',
                    'priority' => 50,
                    'parent_id' => null,
                    'name' => 'Reviews',
                    'icon' => 'ti ti-star', // Modern Icon
                    'url' => route('reviews.index'),
                    'permissions' => ['reviews.index'],
                ]);
        });
    }
}
