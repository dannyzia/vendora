<?php

return [
    [
        'name' => 'RFQ',
        'flag' => 'rfq.index',
    ],
    [
        'name' => 'Create',
        'flag' => 'rfq.create',
        'parent_flag' => 'rfq.index',
    ],
    [
        'name' => 'Edit',
        'flag' => 'rfq.edit',
        'parent_flag' => 'rfq.index',
    ],
    [
        'name' => 'Delete',
        'flag' => 'rfq.destroy',
        'parent_flag' => 'rfq.index',
    ],
    [
        'name' => 'Quotes',
        'flag' => 'rfq.quotes.index',
        'parent_flag' => 'rfq.index',
    ],
    [
        'name' => 'Settings',
        'flag' => 'rfq.settings',
        'parent_flag' => 'rfq.index',
    ],
];
