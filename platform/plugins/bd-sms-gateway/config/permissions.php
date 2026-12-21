<?php

return [
    ['name' => 'BD SMS Gateway', 'flag' => 'bd-sms.index'],
    ['name' => 'Delivery logs', 'flag' => 'bd-sms.logs.index', 'parent_flag' => 'bd-sms.index'],
    ['name' => 'Delete delivery logs', 'flag' => 'bd-sms.logs.destroy', 'parent_flag' => 'bd-sms.logs.index'],
    ['name' => 'SMS templates', 'flag' => 'bd-sms.templates.index', 'parent_flag' => 'bd-sms.index'],
    ['name' => 'Create templates', 'flag' => 'bd-sms.templates.create', 'parent_flag' => 'bd-sms.templates.index'],
    ['name' => 'Edit templates', 'flag' => 'bd-sms.templates.edit', 'parent_flag' => 'bd-sms.templates.index'],
    ['name' => 'Delete templates', 'flag' => 'bd-sms.templates.destroy', 'parent_flag' => 'bd-sms.templates.index'],
    ['name' => 'Gateways', 'flag' => 'bd-sms.gateways.index', 'parent_flag' => 'bd-sms.index'],
    ['name' => 'Configure gateways', 'flag' => 'bd-sms.gateways.edit', 'parent_flag' => 'bd-sms.gateways.index'],
    ['name' => 'Send test SMS', 'flag' => 'bd-sms.gateways.test', 'parent_flag' => 'bd-sms.gateways.index'],
    ['name' => 'OTP logs', 'flag' => 'bd-sms.otps.index', 'parent_flag' => 'bd-sms.index'],
    ['name' => 'Settings', 'flag' => 'bd-sms.settings', 'parent_flag' => 'bd-sms.index'],
];
