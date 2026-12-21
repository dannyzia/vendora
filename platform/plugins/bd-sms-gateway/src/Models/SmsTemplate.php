<?php

namespace Ashikul\BdSmsGateway\Models;

use Botble\Base\Models\BaseModel;

class SmsTemplate extends BaseModel
{
    protected $table = 'bd_sms_templates';

    protected $fillable = ['name', 'key', 'language', 'content', 'gateway', 'sender_id', 'is_active', 'variables'];

    protected $casts = [
        'is_active' => 'boolean',
        'variables' => 'array',
    ];
}
