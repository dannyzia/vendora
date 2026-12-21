<?php

namespace Botble\Reviews\Models;

use Botble\Base\Casts\SafeContent;
use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Models\BaseModel;

class Review extends BaseModel
{
    protected $table = 'reviews';

    protected $fillable = [
        'star',
        'comment',
        'reference_type',
        'reference_id',
        'customer_name',
        'customer_email',
        'status',
    ];

    protected $casts = [
        'comment' => SafeContent::class,
    ];
}
