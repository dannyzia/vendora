<?php

if (!function_exists('get_active_auctions')) {
    function get_active_auctions(int $limit = 10, ?int $categoryId = null)
    {
        return \Vendora\Auction\Models\Auction::query()
            ->active()
            ->when($categoryId, fn($q) => $q->where('category_id', $categoryId))
            ->orderByDesc('bid_count')
            ->limit($limit)
            ->get();
    }
}

if (!function_exists('get_ending_soon_auctions')) {
    function get_ending_soon_auctions(int $hours = 24, int $limit = 10)
    {
        return \Vendora\Auction\Models\Auction::query()
            ->ending($hours)
            ->limit($limit)
            ->get();
    }
}

if (!function_exists('get_auction_by_slug')) {
    function get_auction_by_slug(string $slug)
    {
        return \Vendora\Auction\Models\Auction::query()
            ->where('slug', $slug)
            ->first();
    }
}

if (!function_exists('format_auction_time_remaining')) {
    function format_auction_time_remaining(\Vendora\Auction\Models\Auction $auction): string
    {
        if ($auction->is_ended) {
            return 'Ended';
        }
        
        $diff = $auction->end_time->diff(now());
        
        if ($diff->days > 0) {
            return $diff->days . 'd ' . $diff->h . 'h';
        }
        if ($diff->h > 0) {
            return $diff->h . 'h ' . $diff->i . 'm';
        }
        return $diff->i . 'm ' . $diff->s . 's';
    }
}
