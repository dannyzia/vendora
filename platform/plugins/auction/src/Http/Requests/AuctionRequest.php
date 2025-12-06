<?php

namespace Vendora\Auction\Http\Requests;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Support\Http\Requests\Request;
use Vendora\Auction\Enums\AuctionConditionEnum;
use Vendora\Auction\Enums\AuctionStatusEnum;

class AuctionRequest extends Request
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'content' => 'nullable|string',
            'image' => 'nullable|string',
            'images' => 'nullable|array',
            'starting_price' => 'required|numeric|min:0',
            'reserve_price' => 'nullable|numeric|min:0',
            'buy_now_price' => 'nullable|numeric|min:0',
            'min_bid_increment' => 'nullable|numeric|min:0',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
            'auto_extend' => 'nullable|boolean',
            'extend_minutes' => 'nullable|integer|min:1',
            'store_id' => 'nullable|exists:mp_stores,id',
            'customer_id' => 'nullable|exists:ec_customers,id',
            'seller_type' => 'nullable|in:vendor,guest',
            'product_id' => 'nullable|exists:ec_products,id',
            'category_id' => 'nullable|exists:ec_product_categories,id',
            'status' => 'nullable|in:' . implode(',', AuctionStatusEnum::values()),
            'condition' => 'nullable|in:' . implode(',', AuctionConditionEnum::values()),
            'location' => 'nullable|string|max:255',
            'shipping_available' => 'nullable|boolean',
            'shipping_cost' => 'nullable|numeric|min:0',
        ];
    }
}
