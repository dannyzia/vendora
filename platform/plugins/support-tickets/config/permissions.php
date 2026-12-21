<?php

declare(strict_types=1);

return [
    [
        'name'        => 'Support Tickets',
        'flag'        => 'plugins.support-tickets',
        'parent_flag' => 'core.cms',
    ],
    ['name' => 'Tickets', 'flag' => 'st-tickets.index',   'parent_flag' => 'plugins.support-tickets'],
    ['name' => 'View',    'flag' => 'st-tickets.show',    'parent_flag' => 'st-tickets.index'],
    ['name' => 'Reply',   'flag' => 'st-tickets.reply',   'parent_flag' => 'st-tickets.index'],
    ['name' => 'Update',  'flag' => 'st-tickets.update',  'parent_flag' => 'st-tickets.index'],
    ['name' => 'Delete',  'flag' => 'st-tickets.destroy', 'parent_flag' => 'st-tickets.index'],
    ['name' => 'Support tickets settings', 'flag' => 'st-settings.manage', 'parent_flag' => 'plugins.support-tickets'],
];
