<?php

return [
    'name' => 'Auctions',
    'auctions' => 'All Auctions',
    'bids' => 'All Bids',
    'create' => 'Create Auction',
    'edit' => 'Edit Auction',
    
    'statuses' => [
        'draft' => 'Draft',
        'pending' => 'Pending',
        'active' => 'Active',
        'ended' => 'Ended',
        'sold' => 'Sold',
        'cancelled' => 'Cancelled',
    ],
    
    'conditions' => [
        'new' => 'New',
        'used' => 'Used',
        'refurbished' => 'Refurbished',
    ],
    
    'seller_types' => [
        'vendor' => 'Vendor',
        'guest' => 'Guest Seller',
    ],
    
    'messages' => [
        'bid_placed' => 'Bid placed successfully!',
        'bid_too_low' => 'Your bid must be at least :amount',
        'auction_ended' => 'This auction has ended.',
        'cannot_bid_own' => 'You cannot bid on your own auction.',
        'login_required' => 'Please login to place a bid.',
        'auction_created' => 'Auction created successfully!',
        'max_auctions_reached' => 'You have reached the maximum number of active auctions.',
    ],
];
