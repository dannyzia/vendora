<?php

return [
    [
        'name' => 'Auction',
        'flag' => 'plugins.auction',
        'parent_flag' => 'core.cms',
    ],
    [
        'name' => 'Auctions',
        'flag' => 'auction.index',
        'parent_flag' => 'plugins.auction',
    ],
    [
        'name' => 'Create',
        'flag' => 'auction.create',
        'parent_flag' => 'auction.index',
    ],
    [
        'name' => 'Edit',
        'flag' => 'auction.edit',
        'parent_flag' => 'auction.index',
    ],
    [
        'name' => 'Delete',
        'flag' => 'auction.destroy',
        'parent_flag' => 'auction.index',
    ],
    [
        'name' => 'Auction Settings',
        'flag' => 'auction.settings',
        'parent_flag' => 'settings.others',
    ],
];
