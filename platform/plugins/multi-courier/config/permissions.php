<?php
return [
    ['name' => 'Multi Courier', 'flag' => 'multi-courier.index'],
    ['name' => 'Settings', 'flag' => 'multi-courier.settings', 'parent_flag' => 'multi-courier.index'],
    ['name' => 'Send orders', 'flag' => 'multi-courier.send', 'parent_flag' => 'multi-courier.index'],
    ['name' => 'Fraud check', 'flag' => 'multi-courier.fraud', 'parent_flag' => 'multi-courier.index'],
    ['name' => 'License', 'flag' => 'multi-courier.license', 'parent_flag' => 'multi-courier.index'],
];
