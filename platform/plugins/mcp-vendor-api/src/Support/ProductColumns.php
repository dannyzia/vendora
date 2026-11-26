<?php

namespace Botble\McpVendorApi\Support;

class ProductColumns
{
    public const LIST = [
        'id',
        'name',
        'description',
        'sku',
        'price',
        'sale_price',
        'sale_type',
        'start_date',
        'end_date',
        'quantity',
        'stock_status',
        'with_storehouse_management',
        'is_variation',
        'status',
        'store_id',
        'image',
        'images',
        'created_at',
        'updated_at',
    ];

    public const DETAIL = self::LIST;

    public const VARIATION = [
        'id',
        'name',
        'sku',
        'price',
        'sale_price',
        'quantity',
        'stock_status',
        'with_storehouse_management',
        'store_id',
        'is_variation',
    ];

    public const INVENTORY = [
        'id',
        'name',
        'sku',
        'quantity',
        'stock_status',
        'with_storehouse_management',
        'is_variation',
        'store_id',
        'updated_at',
    ];
}
