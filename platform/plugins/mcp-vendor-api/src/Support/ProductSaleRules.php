<?php

namespace Botble\McpVendorApi\Support;

use Botble\Ecommerce\Models\Product;

/**
 * The sale window rules every product write must obey.
 *
 * Kept out of the controller so a bulk import and a single product update cannot
 * disagree about when a sale price is valid: a row whose sale_type is off, or whose
 * sale price exceeds its price, is stored with no sale at all.
 */
class ProductSaleRules
{
    public static function apply(Product $product): void
    {
        if ((int) $product->sale_type === 0) {
            $product->sale_type = 0;
            $product->sale_price = null;
            $product->start_date = null;
            $product->end_date = null;

            return;
        }

        if ($product->sale_price !== null && (float) $product->sale_price > (float) $product->price) {
            $product->sale_price = null;
            $product->sale_type = 0;
            $product->start_date = null;
            $product->end_date = null;
        }
    }
}
