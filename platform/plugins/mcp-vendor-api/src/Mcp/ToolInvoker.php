<?php

namespace Botble\McpVendorApi\Mcp;

use Illuminate\Http\Request;

/**
 * Translates one MCP tool call into the equivalent vendor API request and
 * dispatches it through the application's own router.
 *
 * Nothing is reimplemented here: the tool call runs the same route, the same
 * middleware (token, store resolution, abilities, throttling) and the same
 * controller as a direct API call, so an MCP caller can never reach a code path
 * a bearer token could not reach. The bearer token of the outer request is
 * copied onto the inner one; no vendor or store id is ever passed in.
 */
class ToolInvoker
{
    /**
     * Fields accepted by POST/PATCH /products, mirrored from the standalone server.
     *
     * @var array<int, string>
     */
    protected const PRODUCT_KEYS = [
        'sku', 'description', 'content', 'status', 'price', 'sale_price', 'sale_type',
        'start_date', 'end_date', 'quantity', 'stock_status', 'with_storehouse_management',
        'allow_checkout_when_out_of_stock', 'weight', 'length', 'wide', 'height',
        'image', 'images', 'video_media', 'barcode', 'slug', 'cost_per_item',
        'tax_id', 'price_includes_tax', 'minimum_order_quantity', 'maximum_order_quantity',
    ];

    /**
     * @var array<int, string>
     */
    protected const COUPON_KEYS = [
        'code', 'title', 'value', 'type_option', 'quantity', 'start_date', 'end_date', 'description',
    ];

    /**
     * @var array<int, string>
     */
    protected const RELATION_KEYS = ['related_ids', 'up_sale_ids', 'cross_sale_ids'];

    /**
     * @var array<int, string>
     */
    protected const STORE_KEYS = [
        'name', 'description', 'content', 'email', 'phone', 'address', 'country', 'state',
        'city', 'zip_code', 'company', 'logo', 'logo_square', 'cover_image',
        'vacation_mode', 'vacation_message',
    ];

    /**
     * @var array<int, string>
     */
    protected const SHIPMENT_KEYS = [
        'status', 'tracking_id', 'shipping_company_name', 'tracking_link', 'note',
        'date_shipped', 'estimate_date_shipped',
    ];

    /**
     * @var array<int, string>
     */
    protected const ORDER_ADDRESS_KEYS = [
        'name', 'phone', 'country', 'state', 'city', 'address', 'zip_code',
    ];

    /**
     * @var array<int, string>
     */
    protected const CANCEL_KEYS = ['confirm_cancel', 'reason', 'reason_description'];

    /**
     * @var array<int, string>
     */
    protected const INVENTORY_KEYS = ['quantity', 'stock_status', 'with_storehouse_management'];

    /**
     * @var array<int, string>
     */
    protected const PRICING_KEYS = ['price', 'sale_price', 'sale_type', 'start_date', 'end_date'];

    /**
     * @var array<int, string>
     */
    protected const VARIATION_KEYS = [
        'attribute_ids', 'sku', 'price', 'sale_price', 'sale_type', 'quantity', 'stock_status',
        'with_storehouse_management', 'is_default', 'image', 'description',
    ];

    /**
     * @var array<int, string>
     */
    protected const SUBSCRIPTION_KEYS = [
        'plan_id', 'payment_method', 'auto_renew', 'confirm_purchase', 'billing_save_address',
        'billing_name', 'billing_email', 'billing_phone', 'billing_address', 'billing_country',
        'billing_state', 'billing_city', 'billing_zip_code', 'billing_tax_id',
    ];

    /**
     * @var array<int, string>
     */
    protected const MEDIA_KEYS = ['filename', 'content', 'folder'];

    public function __construct(protected ToolCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function call(Request $origin, string $tool, array $arguments): array
    {
        [$method, $uri, $query, $body] = $this->request($tool, $arguments);

        return $this->dispatch($origin, $method, $uri, $query, $body);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}
     */
    protected function request(string $tool, array $arguments): array
    {
        $base = 'api/v1/vendor-mcp';

        return match ($tool) {
            'vendor_health' => ['GET', $base.'/health', [], []],
            'vendor_get_summary' => ['GET', $base.'/summary', $this->query($arguments, ['from', 'to']), []],
            'vendor_get_revenue_chart' => [
                'GET',
                $base.'/chart/month',
                $this->query($arguments, ['date_from', 'date_to']),
                [],
            ],
            'vendor_list_media' => [
                'GET',
                $base.'/media',
                $this->query($arguments, ['folder', 'search', 'per_page', 'page']),
                [],
            ],
            'vendor_get_media' => ['GET', $base.'/media/'.$this->id($arguments), [], []],
            'vendor_get_store' => ['GET', $base.'/store', [], []],
            'vendor_get_subscription' => ['GET', $base.'/subscription', [], []],
            'vendor_list_subscription_plans' => ['GET', $base.'/subscription/plans', [], []],
            'vendor_list_subscription_invoices' => [
                'GET',
                $base.'/subscription/invoices',
                $this->query($arguments, ['status', 'from', 'to', 'per_page', 'page']),
                [],
            ],
            'vendor_get_subscription_invoice' => ['GET', $base.'/subscription/invoices/'.$this->id($arguments), [], []],
            'vendor_export_products' => [
                'GET',
                $base.'/products/export',
                $this->query($arguments, ['search', 'status', 'stock_status', 'updated_since', 'per_page', 'page']),
                [],
            ],
            'vendor_import_products' => [
                'POST',
                $base.'/products/import',
                [],
                $this->only($arguments, ['products', 'csv', 'dry_run', 'confirm_write']),
            ],
            'vendor_download_product_template' => [
                'POST',
                $base.'/products/template',
                [],
                $this->only($arguments, ['format']),
            ],
            'vendor_validate_import_products' => [
                'POST',
                $base.'/products/validate-import',
                [],
                $this->only($arguments, ['products', 'csv']),
            ],
            'vendor_get_settings' => ['GET', $base.'/settings', [], []],
            'vendor_update_tax_information' => [
                'PATCH',
                $base.'/settings/tax-information',
                [],
                $this->requireFields(
                    $this->only($arguments, ['business_name', 'tax_id', 'address']),
                    'nothing_to_update',
                    'Provide at least one of business_name, tax_id or address.'
                ),
            ],
            'vendor_update_payout_information' => [
                'PATCH',
                $base.'/settings/payout-information',
                [],
                $this->only($arguments, ['payout_payment_method', 'bank_info']),
            ],
            'vendor_list_products' => [
                'GET',
                $base.'/products',
                $this->query($arguments, [
                    'search', 'sku', 'status', 'stock_status', 'is_variation',
                    'low_stock_threshold', 'per_page', 'page',
                ]),
                [],
            ],
            'vendor_get_product' => ['GET', $base.'/products/'.$this->id($arguments), [], []],
            'vendor_list_orders' => [
                'GET',
                $base.'/orders',
                $this->query($arguments, ['status', 'payment_status', 'search', 'from', 'to', 'per_page', 'page']),
                [],
            ],
            'vendor_get_order' => ['GET', $base.'/orders/'.$this->id($arguments), [], []],
            'vendor_list_revenues' => [
                'GET',
                $base.'/revenues',
                $this->query($arguments, ['from', 'to', 'type', 'per_page', 'page']),
                [],
            ],
            'vendor_list_withdrawals' => [
                'GET',
                $base.'/withdrawals',
                $this->query($arguments, ['status', 'per_page', 'page']),
                [],
            ],
            'vendor_update_store' => [
                'PATCH',
                $base.'/store',
                [],
                $this->requireFields($this->only($arguments, self::STORE_KEYS), 'nothing_to_update', 'Provide at least one editable store field.'),
            ],
            'vendor_create_product' => [
                'POST',
                $base.'/products',
                [],
                $this->productPayload($arguments),
            ],
            'vendor_create_product_for_order' => [
                'POST',
                $base.'/products/create-when-creating-order',
                [],
                $this->only($arguments, ['name', 'price', 'quantity', 'status']),
            ],
            'vendor_update_product' => [
                'PATCH',
                $base.'/products/'.$this->id($arguments),
                [],
                $this->requireFields($this->productPayload($arguments), 'nothing_to_update', 'Provide at least one product field.'),
            ],
            'vendor_delete_product' => [
                'DELETE',
                $base.'/products/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_update_inventory' => [
                'PATCH',
                $base.'/products/'.$this->id($arguments).'/inventory',
                [],
                $this->requireFields(
                    $this->only($arguments, self::INVENTORY_KEYS),
                    'nothing_to_update',
                    'Provide quantity, stock_status or with_storehouse_management.'
                ),
            ],
            'vendor_update_pricing' => [
                'PATCH',
                $base.'/products/'.$this->id($arguments).'/pricing',
                [],
                $this->requireFields($this->only($arguments, self::PRICING_KEYS), 'nothing_to_update', 'Provide at least one pricing field.'),
            ],
            'vendor_manage_variations' => $this->variationRequest($arguments, $base),
            'vendor_update_shipment' => [
                'PATCH',
                $base.'/orders/'.$this->id($arguments).'/shipment',
                [],
                $this->requireFields($this->only($arguments, self::SHIPMENT_KEYS), 'nothing_to_update', 'Provide at least one shipment field.'),
            ],
            'vendor_get_shippo_shipment' => ['GET', $base.'/orders/'.$this->id($arguments).'/shippo', [], []],
            'vendor_get_shippo_rates' => ['GET', $base.'/orders/'.$this->id($arguments).'/shippo/rates', [], []],
            'vendor_buy_shippo_label' => [
                'POST',
                $base.'/orders/'.$this->id($arguments).'/shippo/transaction',
                [],
                ['confirm_purchase' => (bool) ($arguments['confirm_purchase'] ?? false)],
            ],
            'vendor_update_shippo_rate' => [
                'PATCH',
                $base.'/orders/'.$this->id($arguments).'/shippo/rate',
                [],
                ['shipping_option' => (string) ($arguments['shipping_option'] ?? '')],
            ],
            'vendor_list_shipments' => [
                'GET',
                $base.'/shipments',
                $this->query($arguments, ['status', 'order_id', 'search', 'per_page', 'page']),
                [],
            ],
            'vendor_get_shipment' => ['GET', $base.'/shipments/'.$this->id($arguments), [], []],
            'vendor_delete_shipment' => [
                'DELETE',
                $base.'/shipments/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_delete_return' => [
                'DELETE',
                $base.'/returns/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_update_order' => [
                'POST',
                $base.'/orders/'.$this->id($arguments).'/edit',
                [],
                $this->requireFields(
                    $this->only($arguments, ['description', 'private_notes']),
                    'nothing_to_update',
                    'Provide description and/or private_notes.'
                ),
            ],
            'vendor_bulk_delete' => [
                'POST',
                $base.'/tables/bulk-actions',
                [],
                [
                    'table' => (string) ($arguments['table'] ?? ''),
                    'ids' => array_values(array_map('intval', (array) ($arguments['ids'] ?? []))),
                    'confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false),
                ],
            ],
            'vendor_delete_order' => [
                'DELETE',
                $base.'/orders/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_request_withdrawal' => [
                'POST',
                $base.'/withdrawals',
                [],
                $this->only($arguments, ['amount', 'description']),
            ],
            'vendor_get_withdrawal' => ['GET', $base.'/withdrawals/'.$this->id($arguments), [], []],
            'vendor_update_withdrawal' => [
                'PATCH',
                $base.'/withdrawals/'.$this->id($arguments),
                [],
                $this->requireFields(
                    $this->only($arguments, ['cancel', 'description']),
                    'nothing_to_update',
                    'Provide cancel and/or description.'
                ),
            ],
            'vendor_confirm_order' => [
                'PATCH',
                $base.'/orders/'.$this->id($arguments).'/confirm',
                [],
                [],
            ],
            'vendor_cancel_order' => [
                'PATCH',
                $base.'/orders/'.$this->id($arguments).'/cancel',
                [],
                $this->only($arguments, self::CANCEL_KEYS),
            ],
            'vendor_update_order_address' => [
                'PATCH',
                $base.'/orders/'.$this->id($arguments).'/address',
                [],
                $this->requireFields(
                    $this->only($arguments, self::ORDER_ADDRESS_KEYS),
                    'nothing_to_update',
                    'Provide at least one shipping address field.'
                ),
            ],
            'vendor_resend_order_email' => [
                'POST',
                $base.'/orders/'.$this->id($arguments).'/resend-confirmation',
                [],
                [],
            ],
            'vendor_update_cod_status' => [
                'PATCH',
                $base.'/orders/'.$this->id($arguments).'/cod-status',
                [],
                ['status' => (string) ($arguments['status'] ?? '')],
            ],
            'vendor_list_returns' => [
                'GET',
                $base.'/returns',
                $this->query($arguments, ['status', 'per_page', 'page']),
                [],
            ],
            'vendor_get_return' => ['GET', $base.'/returns/'.$this->id($arguments), [], []],
            'vendor_update_return' => [
                'PATCH',
                $base.'/returns/'.$this->id($arguments),
                [],
                $this->only($arguments, ['return_status', 'description']),
            ],
            'vendor_list_attributes' => ['GET', $base.'/attributes', [], []],
            'vendor_list_tags' => [
                'GET',
                $base.'/tags',
                $this->query($arguments, ['search', 'per_page', 'page']),
                [],
            ],
            'vendor_set_product_tags' => [
                'PATCH',
                $base.'/products/'.$this->id($arguments).'/tags',
                [],
                ['tags' => array_values((array) ($arguments['tags'] ?? []))],
            ],
            'vendor_set_product_relations' => [
                'PATCH',
                $base.'/products/'.$this->id($arguments).'/relations',
                [],
                $this->requireFields(
                    $this->only($arguments, self::RELATION_KEYS),
                    'nothing_to_update',
                    'Provide related_ids, up_sale_ids or cross_sale_ids.'
                ),
            ],
            'vendor_list_coupons' => [
                'GET',
                $base.'/coupons',
                $this->query($arguments, ['search', 'active', 'per_page', 'page']),
                [],
            ],
            'vendor_create_coupon' => [
                'POST',
                $base.'/coupons',
                [],
                $this->only($arguments, self::COUPON_KEYS),
            ],
            'vendor_generate_coupon_code' => [
                'POST',
                $base.'/coupons/generate-code',
                [],
                [],
            ],
            'vendor_delete_coupon' => [
                'DELETE',
                $base.'/coupons/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_list_specification_groups' => [
                'GET',
                $base.'/specifications/groups',
                $this->query($arguments, ['per_page', 'page']),
                [],
            ],
            'vendor_create_specification_group' => [
                'POST',
                $base.'/specifications/groups',
                [],
                $this->only($arguments, ['name', 'description']),
            ],
            'vendor_update_specification_group' => [
                'PATCH',
                $base.'/specifications/groups/'.$this->id($arguments),
                [],
                $this->requireFields(
                    $this->only($arguments, ['name', 'description']),
                    'nothing_to_update',
                    'Provide name or description.'
                ),
            ],
            'vendor_delete_specification_group' => [
                'DELETE',
                $base.'/specifications/groups/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_list_specification_attributes' => [
                'GET',
                $base.'/specifications/attributes',
                $this->query($arguments, ['group_id', 'per_page', 'page']),
                [],
            ],
            'vendor_create_specification_attribute' => [
                'POST',
                $base.'/specifications/attributes',
                [],
                $this->only($arguments, ['group_id', 'name', 'type', 'default_value', 'options']),
            ],
            'vendor_update_specification_attribute' => [
                'PATCH',
                $base.'/specifications/attributes/'.$this->id($arguments),
                [],
                $this->requireFields(
                    $this->only($arguments, ['group_id', 'name', 'type', 'default_value', 'options']),
                    'nothing_to_update',
                    'Provide group_id, name, type, default_value or options.'
                ),
            ],
            'vendor_delete_specification_attribute' => [
                'DELETE',
                $base.'/specifications/attributes/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_list_specification_tables' => [
                'GET',
                $base.'/specifications/tables',
                $this->query($arguments, ['per_page', 'page']),
                [],
            ],
            'vendor_create_specification_table' => [
                'POST',
                $base.'/specifications/tables',
                [],
                $this->only($arguments, ['name', 'description', 'groups', 'order']),
            ],
            'vendor_update_specification_table' => [
                'PATCH',
                $base.'/specifications/tables/'.$this->id($arguments),
                [],
                $this->requireFields(
                    $this->only($arguments, ['name', 'description', 'groups', 'order']),
                    'nothing_to_update',
                    'Provide name, description or groups.'
                ),
            ],
            'vendor_delete_specification_table' => [
                'DELETE',
                $base.'/specifications/tables/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_list_reviews' => [
                'GET',
                $base.'/reviews',
                $this->query($arguments, ['product_id', 'status', 'star', 'per_page', 'page']),
                [],
            ],
            'vendor_list_messages' => [
                'GET',
                $base.'/messages',
                $this->query($arguments, ['search', 'per_page', 'page']),
                [],
            ],
            'vendor_get_message' => ['GET', $base.'/messages/'.$this->id($arguments), [], []],
            'vendor_delete_message' => [
                'DELETE',
                $base.'/messages/'.$this->id($arguments),
                [],
                ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)],
            ],
            'vendor_subscribe_to_plan' => [
                'POST',
                $base.'/subscription/checkout',
                [],
                $this->only($arguments, self::SUBSCRIPTION_KEYS),
            ],
            'vendor_set_subscription_auto_renew' => [
                'PATCH',
                $base.'/subscription/auto-renew',
                [],
                ['auto_renew' => $arguments['auto_renew'] ?? null],
            ],
            'vendor_cancel_subscription' => [
                'PATCH',
                $base.'/subscription/cancel',
                [],
                ['confirm_cancel' => (bool) ($arguments['confirm_cancel'] ?? false)],
            ],
            'vendor_generate_product_versions' => [
                'POST',
                $base.'/products/'.$this->id($arguments).'/versions/generate',
                [],
                ['attributes' => array_values((array) ($arguments['attributes'] ?? []))],
            ],
            'vendor_update_product_versions' => [
                'PATCH',
                $base.'/products/'.$this->id($arguments).'/versions',
                [],
                ['versions' => (array) ($arguments['versions'] ?? [])],
            ],
            'vendor_get_order_document' => [
                'GET',
                $base.'/orders/'.$this->id($arguments).'/documents/'.$this->documentType($arguments),
                [],
                [],
            ],
            'vendor_get_language_settings' => ['GET', $base.'/settings/language', [], []],
            'vendor_update_language_settings' => [
                'PATCH',
                $base.'/settings/language',
                [],
                $this->only($arguments, ['locale']),
            ],
            'vendor_upload_media' => [
                'POST',
                $base.'/media',
                [],
                $this->only($arguments, self::MEDIA_KEYS),
            ],
            default => throw new ToolInputException('unknown_tool', sprintf('Unknown tool [%s].', $tool)),
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{0: string, 1: string, 2: array<string, mixed>, 3: array<string, mixed>}
     */
    protected function variationRequest(array $arguments, string $base): array
    {
        $action = (string) ($arguments['action'] ?? '');
        $parentId = $this->id($arguments, 'product_id');
        $fields = $this->only($arguments, self::VARIATION_KEYS);

        if ($action === 'create') {
            if (empty($fields['attribute_ids'])) {
                throw new ToolInputException('attribute_ids_required', 'attribute_ids is required for action=create.');
            }

            return ['POST', $base.'/products/'.$parentId.'/variations', [], $fields];
        }

        $variationId = $arguments['variation_id'] ?? null;

        if (! is_numeric($variationId) || (int) $variationId < 1) {
            throw new ToolInputException('variation_id_required', sprintf('variation_id is required for action=%s.', $action));
        }

        $uri = sprintf('%s/products/%d/variations/%d', $base, $parentId, (int) $variationId);

        if ($action === 'delete') {
            return ['DELETE', $uri, [], ['confirm_delete' => (bool) ($arguments['confirm_delete'] ?? false)]];
        }

        return [
            'PATCH',
            $uri,
            [],
            $this->requireFields($fields, 'nothing_to_update', 'Provide at least one variation field.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    protected function productPayload(array $arguments): array
    {
        return $this->only($arguments, array_merge(['name'], self::PRODUCT_KEYS));
    }

    /**
     * Keep only the supplied keys, so an omitted optional field never reaches the
     * API as a null that would clear a column. An explicit null is kept: the API
     * treats it as "clear this field".
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    protected function only(array $arguments, array $keys): array
    {
        $picked = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $arguments)) {
                $picked[$key] = $arguments[$key];
            }
        }

        return $picked;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    protected function query(array $arguments, array $keys): array
    {
        return array_filter(
            $this->only($arguments, $keys),
            static fn (mixed $value): bool => $value !== null && $value !== ''
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function id(array $arguments, string $key = 'id'): int
    {
        $value = $arguments[$key] ?? null;

        if (! is_numeric($value) || (int) $value < 1) {
            throw new ToolInputException('invalid_identifier', sprintf('%s must be a positive integer.', $key));
        }

        return (int) $value;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function documentType(array $arguments): string
    {
        $document = (string) ($arguments['document'] ?? '');

        if (! in_array($document, ['invoice', 'shipping_label', 'payment_proof'], true)) {
            throw new ToolInputException(
                'invalid_document',
                'document must be one of: invoice, shipping_label, payment_proof.'
            );
        }

        return $document;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    protected function requireFields(array $fields, string $code, string $message): array
    {
        if ($fields === []) {
            throw new ToolInputException($code, $message);
        }

        return $fields;
    }

    /**
     * Run the equivalent API request inside this process, with the caller's own
     * bearer token. The outer request instance is restored afterwards.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     * @return array{0: int, 1: array<string, mixed>}
     */
    protected function dispatch(Request $origin, string $method, string $uri, array $query, array $body): array
    {
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => (string) $origin->headers->get('Authorization'),
        ];

        // Build the internal request on the same public origin as the incoming one,
        // so generated URLs (pagination links included) carry the real scheme and
        // host. The origin already respects the framework's trusted-proxy config.
        $target = rtrim($origin->getSchemeAndHttpHost(), '/').'/'.ltrim($uri, '/');

        if ($query !== []) {
            $target .= '?'.http_build_query($query);
        }

        if ($method === 'GET') {
            $request = Request::create($target, 'GET', [], [], [], $server);
        } else {
            $request = Request::create(
                $target,
                $method,
                [],
                [],
                [],
                $server,
                (string) json_encode($body === [] ? (object) [] : $body)
            );
        }

        $previous = app('request');

        try {
            $response = app()->handle($request);
        } finally {
            app()->instance('request', $previous);
        }

        $decoded = json_decode((string) $response->getContent(), true);

        return [
            $response->getStatusCode(),
            is_array($decoded) ? $decoded : ['raw' => (string) $response->getContent()],
        ];
    }
}
