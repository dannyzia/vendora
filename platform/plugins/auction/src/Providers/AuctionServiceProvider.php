<?php

namespace Vendora\Auction\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\DashboardMenu as DashboardMenuSupport;
use Botble\Base\Supports\Helper;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\Ecommerce\Models\Customer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Vendora\Auction\Facades\AuctionHelper;
use Vendora\Auction\Models\Auction;
use Vendora\Auction\Models\AuctionBid;
use Vendora\Auction\Models\AuctionQuestion;
use Vendora\Auction\Models\AuctionWatcher;
use Vendora\Auction\Repositories\Eloquent\AuctionBidRepository;
use Vendora\Auction\Repositories\Eloquent\AuctionRepository;
use Vendora\Auction\Repositories\Interfaces\AuctionBidInterface;
use Vendora\Auction\Repositories\Interfaces\AuctionInterface;

class AuctionServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        $this->app->bind(AuctionInterface::class, function () {
            return new AuctionRepository(new Auction());
        });

        $this->app->bind(AuctionBidInterface::class, function () {
            return new AuctionBidRepository(new AuctionBid());
        });

        Helper::autoload(__DIR__ . '/../../helpers');

        AliasLoader::getInstance()->alias('AuctionHelper', AuctionHelper::class);
    }

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/auction')
            ->loadAndPublishConfigurations(['permissions', 'general'])
            ->loadMigrations()
            ->loadAndPublishTranslations()
            ->loadAndPublishViews()
            ->loadRoutes(['web', 'api']);

        Event::listen(RouteMatched::class, function () {
            DashboardMenu::make()
                ->registerItem([
                    'id' => 'cms-plugins-auction',
                    'priority' => 6,
                    'parent_id' => null,
                    'name' => 'plugins/auction::auction.name',
                    'icon' => 'ti ti-gavel',
                    'url' => route('auction.index'),
                    'permissions' => ['auction.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-auction-list',
                    'priority' => 1,
                    'parent_id' => 'cms-plugins-auction',
                    'name' => 'plugins/auction::auction.auctions',
                    'url' => route('auction.index'),
                    'permissions' => ['auction.index'],
                ])
                ->registerItem([
                    'id' => 'cms-plugins-auction-bids',
                    'priority' => 2,
                    'parent_id' => 'cms-plugins-auction',
                    'name' => 'plugins/auction::auction.bids',
                    'url' => route('auction.bids.index'),
                    'permissions' => ['auction.bids.index'],
                ]);
        });

        // Schedule auction end checker
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->call(function () {
                $this->endExpiredAuctions();
            })->everyMinute();
        });

        // Add auction count to customer
        Customer::resolveRelationUsing('auctions', function ($customer) {
            return $customer->hasMany(Auction::class, 'customer_id');
        });

        Customer::resolveRelationUsing('bids', function ($customer) {
            return $customer->hasMany(AuctionBid::class, 'customer_id');
        });

        Customer::resolveRelationUsing('watchedAuctions', function ($customer) {
            return $customer->hasMany(AuctionWatcher::class, 'customer_id');
        });

        Customer::resolveRelationUsing('wonAuctions', function ($customer) {
            return $customer->hasMany(Auction::class, 'winner_id');
        });
    }

    protected function endExpiredAuctions(): void
    {
        $expiredAuctions = Auction::query()
            ->where('status', 'active')
            ->where('end_time', '<=', now())
            ->get();

        foreach ($expiredAuctions as $auction) {
            $auction->endAuction();
        }
    }
}
