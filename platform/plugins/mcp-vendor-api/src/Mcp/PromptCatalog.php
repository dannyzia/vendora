<?php

namespace Botble\McpVendorApi\Mcp;

/**
 * Task prompts served by the vendor Model Context Protocol endpoint.
 *
 * A prompt is a recipe, not an action: it returns the message a client should
 * send to its model, naming the tools to call and the order to call them in.
 * Nothing is executed here and no ability is consulted — the tools the recipe
 * names still enforce their own scopes when they are called.
 */
class PromptCatalog
{
    /**
     * @return array<int, array{name: string, title: string, description: string, arguments: array<int, array{name: string, description: string, required: bool}>}>
     */
    public function all(): array
    {
        return [
            [
                'name' => 'fulfil_open_orders',
                'title' => 'Fulfil the orders that are waiting',
                'description' => 'Walk the paid orders of this store that are not shipped yet, record tracking, confirm what should be confirmed, and report what needs a human decision.',
                'arguments' => [
                    [
                        'name' => 'status',
                        'description' => 'Order status to work: pending, processing or completed. Defaults to processing.',
                        'required' => false,
                    ],
                    [
                        'name' => 'limit',
                        'description' => 'How many orders to inspect, 1 to 50. Defaults to 20.',
                        'required' => false,
                    ],
                ],
            ],
            [
                'name' => 'restock_low_stock',
                'title' => 'Restock what is running out',
                'description' => 'List the products at or below a stock threshold, then raise quantities back to a working level and report the ones with no supplier decision.',
                'arguments' => [
                    [
                        'name' => 'threshold',
                        'description' => 'Low-stock threshold in units. Defaults to 5.',
                        'required' => false,
                    ],
                ],
            ],
            [
                'name' => 'audit_product_catalog',
                'title' => 'Audit the product catalogue',
                'description' => 'Page through this store catalogue and report products with no price, no stock handling, no image or a broken sale price, fixing only what is safe to fix.',
                'arguments' => [
                    [
                        'name' => 'per_page',
                        'description' => 'Products per page, 1 to 50. Defaults to 50.',
                        'required' => false,
                    ],
                ],
            ],
        ];
    }

    public function has(string $name): bool
    {
        foreach ($this->all() as $prompt) {
            if ($prompt['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{description: string, messages: array<int, array{role: string, content: array{type: string, text: string}}>}|null
     */
    public function get(string $name, array $arguments): ?array
    {
        $text = match ($name) {
            'fulfil_open_orders' => $this->fulfilOpenOrders($arguments),
            'restock_low_stock' => $this->restockLowStock($arguments),
            'audit_product_catalog' => $this->auditProductCatalog($arguments),
            default => null,
        };

        if ($text === null) {
            return null;
        }

        return [
            'description' => $this->descriptionFor($name),
            'messages' => [
                [
                    'role' => 'user',
                    'content' => ['type' => 'text', 'text' => $text],
                ],
            ],
        ];
    }

    protected function descriptionFor(string $name): string
    {
        foreach ($this->all() as $prompt) {
            if ($prompt['name'] === $name) {
                return $prompt['description'];
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function fulfilOpenOrders(array $arguments): string
    {
        $status = $this->choice($arguments, 'status', ['pending', 'processing', 'completed'], 'processing');
        $limit = $this->integer($arguments, 'limit', 20, 1, 50);

        return implode("\n", [
            'Work the open orders of my store. Do not cancel or delete anything.',
            '',
            '1. Call `vendor_health` and stop if it reports the store is not reachable.',
            '2. Call `vendor_list_orders` with `status: "'.$status.'"`, `per_page: '.$limit.'`, `page: 1`.',
            '3. For each order call `vendor_get_order` and check: is it confirmed, does it have a shipment,',
            '   and is the payment completed?',
            '4. If the order is still pending, propose `vendor_confirm_order`. Call it only after I confirm.',
            '5. If the order has no shipment or no tracking id, ask me for the carrier and tracking id, then call',
            '   `vendor_update_shipment` with `status: "picking"` or `"delivered"` as appropriate.',
            '6. If the payment method is cash on delivery and I tell you the cash arrived, call',
            '   `vendor_update_cod_status` with `status: "completed"`. Never guess that the cash arrived.',
            '7. Next page only while a page comes back full; then stop.',
            '',
            'Finish with a table: order code, customer status, what you changed, and what still needs me.',
            'If a call returns `missing_token_ability`, tell me which ability the token needs.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function restockLowStock(array $arguments): string
    {
        $threshold = $this->integer($arguments, 'threshold', 5, 0, 100000);

        return implode("\n", [
            'Find what is running out in my store and restock it, within these rules.',
            '',
            '1. Call `vendor_get_summary` and note the low-stock count it reports.',
            '2. Call `vendor_list_products` with `low_stock_threshold: '.$threshold.'`, `per_page: 50`.',
            '3. For every product returned, call `vendor_get_product` and read the real quantity, including',
            '   variations. Configurable products keep their stock on the variations.',
            '4. Ask me for the new quantity per product. Do not invent supplier lead times or costs.',
            '5. For simple products call `vendor_update_inventory` with `quantity` and, when the quantity is',
            '   zero, `stock_status: "out_of_stock"`. For a variation, call `vendor_manage_variations` with',
            '   `action: "update"` and the variation id.',
            '6. Do not change prices to move stock. Do not delete a product that ran out.',
            '',
            'Finish with a table: product, quantity before, quantity now, and the products still waiting on me.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function auditProductCatalog(array $arguments): string
    {
        $perPage = $this->integer($arguments, 'per_page', 50, 1, 50);

        return implode("\n", [
            'Audit the catalogue of my store and fix only what is objectively broken.',
            '',
            '1. Call `vendor_list_products` with `per_page: '.$perPage.'` and page through until a page comes',
            '   back short. For each product call `vendor_get_product`.',
            '2. Flag a product when: price is 0 or null, `sale_price` is greater than `price`, stock handling is',
            '   on but quantity is negative, the product is published with no image, or a variation is missing a',
            '   price or an SKU.',
            '3. Fix only these, one call per product, and only after I approve the list:',
            '   `vendor_update_pricing` for a wrong or inverted sale price, `vendor_update_inventory` for a',
            '   negative quantity, `vendor_manage_variations` for a variation with no price.',
            '4. Never delete a product, never change a name, and never import anything.',
            '5. If a call returns `configurable_product_pricing_unsupported`, set the price on the variations',
            '   instead of the parent product.',
            '',
            'Finish with two lists: what you changed, and what needs my decision (missing images, missing',
            'prices I cannot infer, drafts that look abandoned).',
        ]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<int, string>  $allowed
     */
    protected function choice(array $arguments, string $key, array $allowed, string $default): string
    {
        $value = $arguments[$key] ?? null;

        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function integer(array $arguments, string $key, int $default, int $min, int $max): int
    {
        $value = $arguments[$key] ?? null;

        if (! is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }
}
