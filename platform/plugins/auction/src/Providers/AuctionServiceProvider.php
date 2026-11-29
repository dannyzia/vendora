<?php

namespace Vendora\Auction\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Facades\MetaBox;
use Botble\Base\Forms\Fields\HtmlField;
use Botble\Base\Supports\Helper;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Vendora\Auction\Facades\AuctionHelper;
use Vendora\Auction\Models\Auction;
use Vendora\Auction\Models\AuctionBid;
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
            return new AuctionRepository(new Auction);
        });

        $this->app->bind(AuctionBidInterface::class, function () {
            return new AuctionBidRepository(new AuctionBid);
        });

        Helper::autoload(__DIR__.'/../../helpers');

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

        // Add auction fields to product form
        add_filter(BASE_FILTER_BEFORE_RENDER_FORM, function ($form, $data) {
            if (get_class($data) === Product::class) {
                // HtmlField renders the rendered partial; the previous value was a view
                // path passed as a field type, which threw InvalidArgumentException and
                // broke the whole product form (admin and vendor create/edit).
                $form->addAfter('price', 'auction_fields', HtmlField::class, [
                    'html' => view('plugins/auction::product-auction-fields', ['product' => $data])->render(),
                ]);
            }

            return $form;
        }, 120, 2);

        // Handle product save to create/update auction
        Product::saved(function ($product) {
            $enableAuction = request()->input('enable_auction');

            if ($enableAuction) {
                // Save auction meta data
                MetaBox::saveMetaBoxData($product, 'enable_auction', true);
                MetaBox::saveMetaBoxData($product, 'auction_starting_price', request()->input('auction_starting_price'));
                MetaBox::saveMetaBoxData($product, 'auction_reserve_price', request()->input('auction_reserve_price'));
                MetaBox::saveMetaBoxData($product, 'auction_buy_now_price', request()->input('auction_buy_now_price'));
                MetaBox::saveMetaBoxData($product, 'auction_duration', request()->input('auction_duration', 7));
                MetaBox::saveMetaBoxData($product, 'auction_condition', request()->input('auction_condition', 'new'));
                MetaBox::saveMetaBoxData($product, 'auction_auto_extend', request()->input('auction_auto_extend', false));
                MetaBox::saveMetaBoxData($product, 'auction_shipping_cost', request()->input('auction_shipping_cost'));
                MetaBox::saveMetaBoxData($product, 'auction_location', request()->input('auction_location'));

                // Create or update auction
                $auction = Auction::query()->where('product_id', $product->id)->first();

                $auctionData = [
                    'name' => $product->name,
                    'slug' => $product->slug.'-auction',
                    'description' => $product->description,
                    'content' => $product->content,
                    'image' => $product->image,
                    'images' => $product->images,
                    'starting_price' => request()->input('auction_starting_price'),
                    'reserve_price' => request()->input('auction_reserve_price'),
                    'buy_now_price' => request()->input('auction_buy_now_price'),
                    'min_bid_increment' => max(1, request()->input('auction_starting_price', 0) * 0.05),
                    'start_time' => $auction->start_time ?? now(),
                    'end_time' => $auction->end_time ?? now()->addDays(request()->input('auction_duration', 7)),
                    'auto_extend' => request()->input('auction_auto_extend', true),
                    'condition' => request()->input('auction_condition', 'new'),
                    'location' => request()->input('auction_location'),
                    'shipping_cost' => request()->input('auction_shipping_cost'),
                    'category_id' => $product->categories->first()->id ?? null,
                    'product_id' => $product->id,
                    'store_id' => $product->store_id,
                    'status' => $auction->status ?? 'active',
                ];

                if ($auction) {
                    $auction->update($auctionData);
                } else {
                    Auction::query()->create($auctionData);
                }
            } else {
                // Remove auction if exists
                MetaBox::saveMetaBoxData($product, 'enable_auction', false);
                Auction::query()->where('product_id', $product->id)->delete();
            }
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

        // Add auction relationship to ProductCategory
        ProductCategory::resolveRelationUsing('auctions', function ($category) {
            return $category->hasMany(Auction::class, 'category_id');
        });

        // Hook into product detail page to show auction widget
        add_filter('ecommerce_product_detail_extra_html', function ($html, $product) {
            if ($product->getMetaData('enable_auction', true)) {
                return $html.view('plugins/auction::product-auction-widget', ['product' => $product])->render();
            }

            return $html;
        }, 10, 2);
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
