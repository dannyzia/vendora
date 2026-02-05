<?php

namespace Vendora\Auction\Http\Controllers\API;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Ecommerce\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Vendora\Auction\Models\Auction;
use Vendora\Auction\Models\AuctionWatcher;

class AuctionAPIController extends BaseController
{
    public function index(Request $request)
    {
        $auctions = Auction::query()
            ->active()
            ->with(['category', 'store', 'customer'])
            ->when($request->category_id, fn ($q) => $q->where('category_id', $request->category_id))
            ->when($request->search, fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->sort === 'ending_soon', fn ($q) => $q->orderBy('end_time'))
            ->when($request->sort === 'price_low', fn ($q) => $q->orderByRaw('COALESCE(current_bid, starting_price) ASC'))
            ->when($request->sort === 'price_high', fn ($q) => $q->orderByRaw('COALESCE(current_bid, starting_price) DESC'))
            ->when($request->sort === 'newest', fn ($q) => $q->orderByDesc('created_at'))
            ->when($request->sort === 'most_bids', fn ($q) => $q->orderByDesc('bid_count'))
            ->paginate($request->per_page ?? 12);

        return response()->json([
            'success' => true,
            'data' => $auctions,
        ]);
    }

    public function show(int $id)
    {
        $auction = Auction::query()
            ->with(['category', 'store', 'customer', 'bids.customer', 'questions' => fn ($q) => $q->public()->answered()])
            ->findOrFail($id);

        // Increment view count
        $auction->increment('view_count');

        return response()->json([
            'success' => true,
            'data' => $auction,
        ]);
    }

    public function placeBid(Request $request, int $id, BaseHttpResponse $response)
    {
        $auction = Auction::query()->findOrFail($id);

        // Validate
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:'.$auction->next_min_bid,
            'max_auto_bid' => 'nullable|numeric|min:'.$auction->next_min_bid,
        ]);

        if ($validator->fails()) {
            return $response
                ->setError()
                ->setCode(422)
                ->setMessage($validator->errors()->first());
        }

        // Check if auction is active
        if (! $auction->is_active) {
            return $response
                ->setError()
                ->setCode(400)
                ->setMessage('This auction is not active.');
        }

        // Get customer (from auth or session)
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response
                ->setError()
                ->setCode(401)
                ->setMessage('Please login to place a bid.');
        }

        // Check if customer is the seller
        if (
            (($auction->getRawOriginal('seller_type') ?: (string) $auction->seller_type) === 'vendor' && $auction->store?->customer_id === $customer->id) ||
            (($auction->getRawOriginal('seller_type') ?: (string) $auction->seller_type) === 'guest' && $auction->customer_id === $customer->id)
        ) {
            return $response
                ->setError()
                ->setCode(400)
                ->setMessage('You cannot bid on your own auction.');
        }

        // Place bid
        $bid = $auction->placeBid(
            $customer,
            $request->amount,
            $request->max_auto_bid
        );

        return $response
            ->setMessage('Bid placed successfully!')
            ->setData([
                'bid' => $bid,
                'auction' => $auction->fresh(),
            ]);
    }

    public function watch(Request $request, int $id, BaseHttpResponse $response)
    {
        $auction = Auction::query()->findOrFail($id);

        $customer = auth('customer')->user();
        if (! $customer) {
            return $response
                ->setError()
                ->setCode(401)
                ->setMessage('Please login to watch auctions.');
        }

        $watcher = AuctionWatcher::query()->updateOrCreate(
            [
                'auction_id' => $auction->id,
                'customer_id' => $customer->id,
            ],
            [
                'notify_outbid' => $request->notify_outbid ?? true,
                'notify_ending' => $request->notify_ending ?? true,
            ]
        );

        $auction->increment('watch_count');

        return $response
            ->setMessage('Auction added to watchlist!')
            ->setData(['watcher' => $watcher]);
    }

    public function unwatch(int $id, BaseHttpResponse $response)
    {
        $auction = Auction::query()->findOrFail($id);

        $customer = auth('customer')->user();
        if (! $customer) {
            return $response
                ->setError()
                ->setCode(401)
                ->setMessage('Please login.');
        }

        AuctionWatcher::query()
            ->where('auction_id', $auction->id)
            ->where('customer_id', $customer->id)
            ->delete();

        $auction->decrement('watch_count');

        return $response->setMessage('Auction removed from watchlist.');
    }

    public function askQuestion(Request $request, int $id, BaseHttpResponse $response)
    {
        $auction = Auction::query()->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'question' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $response
                ->setError()
                ->setCode(422)
                ->setMessage($validator->errors()->first());
        }

        $customer = auth('customer')->user();
        if (! $customer) {
            return $response
                ->setError()
                ->setCode(401)
                ->setMessage('Please login to ask questions.');
        }

        $question = $auction->questions()->create([
            'customer_id' => $customer->id,
            'question' => $request->question,
        ]);

        return $response
            ->setMessage('Question submitted!')
            ->setData(['question' => $question]);
    }

    public function getBids(int $id)
    {
        $auction = Auction::query()->findOrFail($id);

        $bids = $auction->bids()
            ->with('customer:id,name')
            ->orderByDesc('amount')
            ->limit(50)
            ->get()
            ->map(function ($bid) {
                return [
                    'id' => $bid->id,
                    'amount' => $bid->amount,
                    'bidder' => $bid->customer->name ?? 'Anonymous',
                    'is_winning' => $bid->is_winning,
                    'is_auto_bid' => $bid->is_auto_bid,
                    'created_at' => $bid->created_at->diffForHumans(),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $bids,
        ]);
    }

    public function endingSoon(Request $request)
    {
        $hours = $request->hours ?? 24;

        $auctions = Auction::query()
            ->ending($hours)
            ->with(['category'])
            ->orderBy('end_time')
            ->limit($request->limit ?? 10)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $auctions,
        ]);
    }

    public function featured(Request $request)
    {
        $auctions = Auction::query()
            ->active()
            ->orderByDesc('bid_count')
            ->limit($request->limit ?? 8)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $auctions,
        ]);
    }
}
