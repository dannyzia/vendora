<?php

namespace Vendora\Auction\Http\Controllers\Fronts;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\SeoHelper\Facades\SeoHelper;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Vendora\Auction\Enums\AuctionStatusEnum;
use Vendora\Auction\Enums\SellerTypeEnum;
use Vendora\Auction\Facades\AuctionHelper;
use Vendora\Auction\Models\Auction;

class PublicAuctionController extends Controller
{
    public function index(Request $request)
    {
        SeoHelper::setTitle('Auctions');

        $auctions = Auction::query()
            ->active()
            ->with(['category', 'store', 'customer'])
            ->when($request->category, fn ($q) => $q->where('category_id', $request->category))
            ->when($request->condition, fn ($q) => $q->where('condition', $request->condition))
            ->when($request->min_price, fn ($q) => $q->where('starting_price', '>=', $request->min_price))
            ->when($request->max_price, fn ($q) => $q->where('starting_price', '<=', $request->max_price))
            ->when($request->search, fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->sort === 'ending', fn ($q) => $q->orderBy('end_time'))
            ->when($request->sort === 'price_asc', fn ($q) => $q->orderByRaw('COALESCE(current_bid, starting_price) ASC'))
            ->when($request->sort === 'price_desc', fn ($q) => $q->orderByRaw('COALESCE(current_bid, starting_price) DESC'))
            ->when($request->sort === 'bids', fn ($q) => $q->orderByDesc('bid_count'))
            ->when(! $request->sort, fn ($q) => $q->orderByDesc('created_at'))
            ->paginate(12);

        $categories = ProductCategory::query()
            ->whereHas('auctions')
            ->withCount(['auctions' => fn ($q) => $q->active()])
            ->get();

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('Auctions'));

        return Theme::scope('auction.index', compact('auctions', 'categories'))->render();
    }

    public function show(string $slug)
    {
        $auction = Auction::query()
            ->where('slug', $slug)
            ->with(['category', 'store', 'customer', 'bids.customer', 'questions' => fn ($q) => $q->public()->answered()])
            ->firstOrFail();

        if (! $auction->is_active && $auction->status !== AuctionStatusEnum::ENDED && $auction->status !== AuctionStatusEnum::SOLD) {
            abort(404);
        }

        $auction->increment('view_count');

        SeoHelper::setTitle($auction->name);
        SeoHelper::setDescription($auction->description);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('Auctions'), route('public.auctions'))
            ->add($auction->name);

        $relatedAuctions = Auction::query()
            ->active()
            ->where('id', '!=', $auction->id)
            ->where('category_id', $auction->category_id)
            ->limit(4)
            ->get();

        return Theme::scope('auction.show', compact('auction', 'relatedAuctions'))->render();
    }

    public function placeBid(Request $request, string $slug, BaseHttpResponse $response)
    {
        $auction = Auction::query()->where('slug', $slug)->firstOrFail();

        $request->validate([
            'amount' => 'required|numeric|min:'.$auction->next_min_bid,
            'max_auto_bid' => 'nullable|numeric|gte:amount',
        ]);

        if (! $auction->is_active) {
            return $response
                ->setError()
                ->setMessage('This auction has ended.');
        }

        $customer = auth('customer')->user();
        if (! $customer) {
            return $response
                ->setError()
                ->setMessage('Please login to place a bid.');
        }

        // Check if customer is the seller
        if (
            ($auction->seller_type === SellerTypeEnum::VENDOR && $auction->store?->customer_id === $customer->id) ||
            ($auction->seller_type === SellerTypeEnum::GUEST && $auction->customer_id === $customer->id)
        ) {
            return $response
                ->setError()
                ->setMessage('You cannot bid on your own auction.');
        }

        $bid = $auction->placeBid($customer, $request->amount, $request->max_auto_bid);

        return $response
            ->setMessage('Bid placed successfully! You are now the highest bidder.')
            ->setData([
                'current_bid' => $auction->fresh()->current_bid,
                'bid_count' => $auction->fresh()->bid_count,
                'next_min_bid' => $auction->fresh()->next_min_bid,
            ]);
    }

    public function create()
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('Create Auction');

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('Auctions'), route('public.auctions'))
            ->add(__('Create Auction'));

        $categories = ProductCategory::query()->where('status', 'published')->get();

        return Theme::scope('auction.create', compact('categories'))->render();
    }

    public function store(Request $request, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'required|string',
            'category_id' => 'required|exists:ec_product_categories,id',
            'starting_price' => 'required|numeric|min:1',
            'reserve_price' => 'nullable|numeric|gte:starting_price',
            'buy_now_price' => 'nullable|numeric|gte:starting_price',
            'duration' => 'required|integer|min:1|max:30',
            'condition' => 'required|in:new,used,refurbished',
            'image' => 'required|string',
        ]);

        // Check guest auction limit
        if (! $customer->is_vendor && AuctionHelper::allowGuestSellers()) {
            $guestAuctionCount = Auction::query()
                ->byGuestSeller($customer->id)
                ->whereIn('status', ['draft', 'pending', 'active'])
                ->count();

            if ($guestAuctionCount >= AuctionHelper::getMaxGuestAuctions()) {
                return $response
                    ->setError()
                    ->setMessage('You have reached the maximum number of active auctions for guest sellers.');
            }
        }

        $auction = Auction::query()->create([
            'name' => $request->name,
            'slug' => \Illuminate\Support\Str::slug($request->name).'-'.uniqid(),
            'description' => $request->description,
            'content' => $request->content,
            'category_id' => $request->category_id,
            'starting_price' => $request->starting_price,
            'reserve_price' => $request->reserve_price,
            'buy_now_price' => $request->buy_now_price,
            'min_bid_increment' => max(1, $request->starting_price * (AuctionHelper::getMinBidIncrement() / 100)),
            'start_time' => now(),
            'end_time' => now()->addDays($request->duration),
            'condition' => $request->condition,
            'image' => $request->image,
            'images' => $request->images,
            'location' => $request->location,
            'shipping_available' => $request->shipping_available ?? true,
            'shipping_cost' => $request->shipping_cost,
            'customer_id' => $customer->id,
            'store_id' => $customer->store?->id,
            'seller_type' => $customer->is_vendor ? SellerTypeEnum::VENDOR : SellerTypeEnum::GUEST,
            'status' => AuctionStatusEnum::ACTIVE,
        ]);

        return $response
            ->setNextUrl(route('public.auction.show', $auction->slug))
            ->setMessage('Auction created successfully!');
    }

    public function myAuctions()
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('My Auctions');

        $auctions = Auction::query()
            ->where(function ($q) use ($customer) {
                $q->where('customer_id', $customer->id)
                    ->orWhere(function ($q2) use ($customer) {
                        $q2->where('seller_type', SellerTypeEnum::VENDOR)
                            ->whereHas('store', fn ($q3) => $q3->where('customer_id', $customer->id));
                    });
            })
            ->orderByDesc('created_at')
            ->paginate(10);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('My Auctions'));

        return Theme::scope('auction.my-auctions', compact('auctions'))->render();
    }

    public function myBids()
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('My Bids');

        $bids = $customer->bids()
            ->with(['auction'])
            ->orderByDesc('created_at')
            ->paginate(10);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('My Bids'));

        return Theme::scope('auction.my-bids', compact('bids'))->render();
    }

    public function wonAuctions()
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('Won Auctions');

        $auctions = Auction::query()
            ->where('winner_id', $customer->id)
            ->where('status', AuctionStatusEnum::SOLD)
            ->orderByDesc('end_time')
            ->paginate(10);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('Won Auctions'));

        return Theme::scope('auction.won-auctions', compact('auctions'))->render();
    }
}
