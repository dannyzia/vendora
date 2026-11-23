<?php

namespace Botble\McpAdminApi\Support;

use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Exceptions\ApiRuleViolationException;

/**
 * The >50% price-drop guardrail shared by `PATCH /products/{id}/pricing` and the
 * full product update. A human has to acknowledge a large drop explicitly.
 */
final class PriceDropGuard
{
    public static function effectivePrice(Product $product): float
    {
        $price = (float) $product->price;

        if ((int) $product->sale_type !== 1 || $product->sale_price === null) {
            return $price;
        }

        if ($product->start_date && $product->start_date->isFuture()) {
            return $price;
        }

        if ($product->end_date && $product->end_date->isPast()) {
            return $price;
        }

        $salePrice = (float) $product->sale_price;

        return $salePrice > 0 ? $salePrice : $price;
    }

    /**
     * @param  array{price?: float|null, sale_price?: float|null}  $after
     */
    public static function assert(Product $product, array $after, bool $confirmed): void
    {
        $price = $after['price'] ?? (float) $product->price;
        $salePrice = array_key_exists('sale_price', $after)
            ? $after['sale_price']
            : ($product->sale_price !== null ? (float) $product->sale_price : null);

        if ($salePrice !== null && $salePrice > $price) {
            throw new ApiRuleViolationException(
                'sale_price_exceeds_price',
                'sale_price must be less than or equal to price.'
            );
        }

        $currentEffective = self::effectivePrice($product);

        if ($currentEffective <= 0) {
            return;
        }

        $thresholdPercent = (int) config('plugins.mcp-admin-api.general.price_change.max_drop_percent', 50);
        $floor = $currentEffective * (1 - ($thresholdPercent / 100));

        $violations = [];

        if ($price < $floor) {
            $violations['price'] = $price;
        }

        if ($salePrice !== null && $salePrice < $floor) {
            $violations['sale_price'] = $salePrice;
        }

        if ($violations && ! $confirmed) {
            throw new ApiRuleViolationException(
                'price_drop_confirmation_required',
                sprintf(
                    'The new price drops more than %d%% below the current effective price. Resend with confirm_large_change=true to proceed.',
                    $thresholdPercent
                ),
                422,
                [
                    'current_effective_price' => $currentEffective,
                    'minimum_allowed_price' => $floor,
                    'violating_fields' => array_keys($violations),
                ]
            );
        }
    }
}
