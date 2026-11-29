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

    public const DETAIL = [
        'id',
        'name',
        'description',
        'content',
        'slug',
        'sku',
        'price',
        'sale_price',
        'sale_type',
        'start_date',
        'end_date',
        'quantity',
        'stock_status',
        'with_storehouse_management',
        'allow_checkout_when_out_of_stock',
        'weight',
        'length',
        'wide',
        'height',
        'barcode',
        'cost_per_item',
        'tax_id',
        'price_includes_tax',
        'minimum_order_quantity',
        'maximum_order_quantity',
        'specification_table_id',
        'video_media',
        'is_variation',
        'status',
        'store_id',
        'image',
        'images',
        'created_at',
        'updated_at',
    ];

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
