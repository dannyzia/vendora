<?php

namespace Botble\McpVendorApi\Mcp;

/**
 * Tool catalogue served by the Model Context Protocol endpoint.
 *
 * Names, titles, descriptions, input schemas and required abilities mirror the
 * standalone `vendora-vendor-mcp` server, so a vendor sees the same tools
 * whether they connect over stdio or through a remote connector.
 *
 * Every tool addresses the store bound to the bearer token; none accepts a
 * store_id, vendor_id or customer_id.
 */
class ToolCatalog
{
    /**
     * MCP behaviour hints: a read tool never mutates state and may be repeated.
     *
     * @var array<string, bool>
     */
    protected const READ_ANNOTATIONS = [
        'readOnlyHint' => true,
        'destructiveHint' => false,
        'idempotentHint' => true,
        'openWorldHint' => true,
    ];

    /**
     * A POST action that changes nothing: it is safe to repeat but returns a new
     * value each time, so it is neither destructive nor idempotent.
     *
     * @var array<string, bool>
     */
    protected const ACTION_ANNOTATIONS = [
        'readOnlyHint' => true,
        'destructiveHint' => false,
        'idempotentHint' => false,
        'openWorldHint' => true,
    ];

    /**
     * @var array<string, bool>
     */
    protected const WRITE_ANNOTATIONS = [
        'readOnlyHint' => false,
        'destructiveHint' => true,
        'idempotentHint' => false,
        'openWorldHint' => true,
    ];

    /**
     * @var array<string, array{title: string, description: string, schema: array<string, mixed>, ability: array<int, string>, annotations: array<string, bool>}>
     */
    protected array $tools;

    public function __construct()
    {
        $this->tools = $this->build();
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        $tools = [];

        foreach ($this->tools as $name => $tool) {
            $tools[] = [
                'name' => $name,
                'title' => $tool['title'],
                'description' => $tool['description'],
                'inputSchema' => $tool['schema'],
                'annotations' => $tool['annotations'],
            ];
        }

        return $tools;
    }

    /**
     * Abilities that permit the tool. The base ability (vendor:read for reads,
     * vendor:write for writes) grants every scope, a scoped ability only its own.
     * An empty list means any valid scoped token may call it.
     *
     * @return array<int, string>
     */
    public function abilitiesFor(string $name): array
    {
        return $this->tools[$name]['ability'] ?? [];
    }

    /**
     * @return array<string, array{title: string, description: string, schema: array<string, mixed>, ability: array<int, string>, annotations: array<string, bool>}>
     */
    protected function build(): array
    {
        $read = self::READ_ANNOTATIONS;
        $write = self::WRITE_ANNOTATIONS;
        $action = self::ACTION_ANNOTATIONS;

        $productFields = self::productFields();
        $storeFields = self::storeFields();
        $pagination = [
            'per_page' => self::number(1, 50, 'integer'),
            'page' => self::number(1, null, 'integer'),
        ];
        $stockStatus = self::enumeration(['in_stock', 'out_of_stock', 'on_backorder']);

        return [
            'vendor_health' => [
                'title' => 'Vendor API health',
                'description' => 'Verify the vendor API is reachable and inspect the authenticated vendor, its store, the token abilities and the rate limits. Call this first when anything looks wrong.',
                'schema' => self::schema(),
                'ability' => [],
                'annotations' => $read,
            ],
            'vendor_get_summary' => [
                'title' => 'Store summary',
                'description' => 'Order count, order total, revenue, order-status breakdown, low-stock count and subscription status for the authenticated store. Defaults to the last 30 days.',
                'schema' => self::schema([
                    'from' => self::text('Start date (YYYY-MM-DD). Defaults to 30 days ago.'),
                    'to' => self::text('End date (YYYY-MM-DD). Defaults to today.'),
                ]),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_get_store' => [
                'title' => 'Get store profile',
                'description' => 'Read the authenticated store profile, status, vacation mode and wallet balances.',
                'schema' => self::schema(),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_update_store' => [
                'title' => 'Update store profile',
                'description' => 'Update contact/description fields or vacation mode of the authenticated store. Status, ownership and verification cannot be changed: the API answers 422 with the rejected field names.',
                'schema' => self::schema($storeFields),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_get_settings' => [
                'title' => 'Get tax and payout settings',
                'description' => 'Tax information and payout method of the authenticated vendor, plus the payout methods this platform allows and the field names each one needs. Stored bank and account values are never returned: only the names of the fields already filled in.',
                'schema' => self::schema(),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_update_tax_information' => [
                'title' => 'Update tax information',
                'description' => 'Set the business name, tax id and tax address the platform keeps for this vendor. Only supplied fields change; the others keep their stored value.',
                'schema' => self::schema([
                    'business_name' => self::text('Registered business name.', 255, 0, true),
                    'tax_id' => self::text('VAT or tax registration number.', 255, 0, true),
                    'address' => self::text('Tax address.', 255, 0, true),
                ]),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_update_payout_information' => [
                'title' => 'Update payout information',
                'description' => 'Choose how this vendor is paid and store the details of that method. Read vendor_get_settings first: payment_method must be one of the method keys it lists, and bank_info must use that method field names. Values are never returned afterwards.',
                'schema' => self::schema([
                    'payout_payment_method' => self::text('Payout method key from vendor_get_settings, e.g. bank_transfer.'),
                    'bank_info' => [
                        'type' => 'object',
                        'description' => 'Field values for the chosen method, keyed by the field names vendor_get_settings lists for it.',
                        'additionalProperties' => ['type' => ['string', 'null']],
                    ],
                ], ['payout_payment_method', 'bank_info']),
                'ability' => ['vendor:write', 'vendor:payouts'],
                'annotations' => $write,
            ],
            'vendor_get_subscription' => [
                'title' => 'Get subscription',
                'description' => 'Current vendor subscription plan, its dates, quota options and the last ten subscription records.',
                'schema' => self::schema(),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_list_products' => [
                'title' => 'List products',
                'description' => 'Paginated list of products owned by this store. Filters: search (name or SKU), sku, status, stock_status, is_variation, low_stock_threshold.',
                'schema' => self::schema([
                    'search' => self::text(),
                    'sku' => self::text(),
                    'status' => self::enumeration(['published', 'draft', 'pending']),
                    'stock_status' => $stockStatus,
                    'is_variation' => self::flag('true = variation rows only. Default false.'),
                    'low_stock_threshold' => self::number(0, null, 'integer'),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_get_product' => [
                'title' => 'Get product',
                'description' => 'One product with its variations and per-variation pricing and stock. A product from another store answers 404.',
                'schema' => self::schema(['id' => self::identifier('Product id owned by the authenticated store.')], ['id']),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_create_product' => [
                'title' => 'Create product',
                'description' => 'Create a product in this store. The store is taken from the token and cannot be chosen. sale_price must not exceed price; sale_type 0 clears the sale fields.',
                'schema' => self::schema(['name' => self::text('Product name.', 255, 1), ...$productFields], ['name']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_create_product_for_order' => [
                'title' => 'Create a product while creating an order',
                'description' => 'The order screen\'s "create a product" modal: creates a simple product in this store from a name and optional price/quantity, then returns it so it can be added to the order. Only these four fields are accepted, store_id cannot be chosen, and status defaults to published.',
                'schema' => self::schema([
                    'name' => self::text('', 250, 1),
                    'price' => ['type' => 'number', 'minimum' => 0, 'description' => 'Defaults to 0, like a blank price field.'],
                    'quantity' => self::number(0, 100000000, 'integer', true),
                    'status' => self::enumeration(['published', 'draft', 'pending']),
                ], ['name']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_update_product' => [
                'title' => 'Update product',
                'description' => 'Patch one product of this store. Only supplied fields change. Fields owned by variations (price, stock, sku, weight…) are ignored and reported in ignored_fields once the product has variations.',
                'schema' => self::schema(['id' => self::identifier('Product id owned by the authenticated store.'), ...$productFields], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_delete_product' => [
                'title' => 'Delete product',
                'description' => 'Permanently delete one product of this store, including its variations. The API refuses without confirm_delete=true; that flag is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Product id owned by the authenticated store.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_update_inventory' => [
                'title' => 'Update inventory',
                'description' => 'Change stock quantity, stock status or storehouse management for one product of this store.',
                'schema' => self::schema([
                    'id' => self::identifier('Product id owned by the authenticated store.'),
                    'quantity' => self::number(0, null, 'integer'),
                    'stock_status' => $stockStatus,
                    'with_storehouse_management' => self::flag(),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:inventory'],
                'annotations' => $write,
            ],
            'vendor_update_pricing' => [
                'title' => 'Update pricing',
                'description' => 'Change price, sale price or sale window for one simple product of this store. Configurable products are rejected with 422 configurable_product_pricing_unsupported; set prices on the variations instead.',
                'schema' => self::schema([
                    'id' => self::identifier('Product id owned by the authenticated store.'),
                    'price' => self::number(0),
                    'sale_price' => self::number(0, null, 'number', true),
                    'sale_type' => self::enumeration([0, 1], '0 = no sale, 1 = sale.'),
                    'start_date' => self::text('e.g. 2026-11-21 00:00:00', 0, 0, true),
                    'end_date' => self::text('e.g. 2026-11-30 23:59:59', 0, 0, true),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_manage_variations' => [
                'title' => 'Create, update or delete a variation',
                'description' => 'Variations of a product in this store. action=create needs attribute_ids and price; action=update patches the supplied fields; action=delete is permanent and needs confirm_delete=true (never set automatically).',
                'schema' => self::schema([
                    'action' => self::enumeration(['create', 'update', 'delete']),
                    'product_id' => self::identifier('The configurable parent product id.'),
                    'variation_id' => self::identifier('Required for update and delete.'),
                    'attribute_ids' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer', 'minimum' => 1],
                        'minItems' => 1,
                    ],
                    'sku' => self::text('', 255),
                    'price' => self::number(0),
                    'sale_price' => self::number(0, null, 'number', true),
                    'sale_type' => self::enumeration([0, 1]),
                    'quantity' => self::number(0, null, 'integer'),
                    'stock_status' => $stockStatus,
                    'with_storehouse_management' => self::flag(),
                    'is_default' => self::flag(),
                    'image' => self::text('', 255),
                    'description' => self::text(),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['action', 'product_id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_orders' => [
                'title' => 'List orders',
                'description' => 'Paginated orders of this store, including pending and unfinished ones. Filters: status, payment_status, search (order code), date range.',
                'schema' => self::schema([
                    'status' => self::enumeration(['pending', 'processing', 'completed', 'canceled', 'partial_returned', 'returned']),
                    'payment_status' => self::enumeration(['pending', 'completed', 'refunding', 'refunded', 'fraud', 'failed', 'canceled']),
                    'search' => self::text('Order code substring.'),
                    'from' => self::text('Start date (YYYY-MM-DD).'),
                    'to' => self::text('End date (YYYY-MM-DD).'),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_get_order' => [
                'title' => 'Get order',
                'description' => 'One order of this store with its items, shipping address and shipment. Only fulfilment data is returned: no customer email or payment credentials.',
                'schema' => self::schema(['id' => self::identifier('Order id belonging to the authenticated store.')], ['id']),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_update_shipment' => [
                'title' => 'Update shipment',
                'description' => 'Create or update the shipment of an order in this store: status, tracking id, carrier, tracking link, note or dates. An order from another store answers 404.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'status' => self::enumeration(['pending', 'picking', 'delivered', 'canceled']),
                    'tracking_id' => self::text('', 255),
                    'shipping_company_name' => self::text('', 255),
                    'tracking_link' => self::text('', 255),
                    'note' => self::text('', 1000),
                    'date_shipped' => self::text(),
                    'estimate_date_shipped' => self::text(),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_get_shippo_shipment' => [
                'title' => 'Get the Shippo panel of an order',
                'description' => 'The vendor dashboard Shippo panel of one order: the quoted shipment, its selected rate, the parcel, the cash-on-delivery amount and whether a label can still be bought. Steps run only when the order uses a Shippo shipping method and has a quoted shipment, and answer 422 not_a_shippo_order or 404 shippo_shipment_not_found otherwise.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                ], ['id']),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_get_shippo_rates' => [
                'title' => 'Re-quote the Shippo rates of an order',
                'description' => 'The panel\'s view-other-rates accordion: re-quote the Shippo shipment stored for the order and list the rates other than the selected one, cheapest first, with the selected rate reported separately.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                ], ['id']),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_buy_shippo_label' => [
                'title' => 'Buy the Shippo label of an order',
                'description' => 'Buy the shipping label of the rate the shipment is on, exactly like the panel\'s ready-to-be-shipped-out button: the shipment gets its tracking id, tracking link, label url and ready-to-be-shipped-out status, with two shipment history rows. It spends the store balance at Shippo and cannot be refunded, so it is refused without confirm_purchase=true; a canceled order, a shipment already on its way or an order without a rate answers 422 transaction_not_allowed.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'confirm_purchase' => self::flag('Set true only after a human explicitly approved spending money on this label.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_update_shippo_rate' => [
                'title' => 'Switch the Shippo rate of an order',
                'description' => 'Move the order and its shipment onto another rate of the re-quoted Shippo shipment, like the panel\'s update-rate button. The order\'s shipping option, and with it the amount the customer is charged, changes; an unknown service token answers 422 rate_not_found.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'shipping_option' => self::text('The servicelevel.token of one of the rates from vendor_get_shippo_rates.', 120),
                ], ['id', 'shipping_option']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_list_shipments' => [
                'title' => 'List shipments',
                'description' => 'Paginated shipments of this store, newest first, the vendor dashboard shipments table. Filters: status, order_id, search (tracking id, carrier or order code).',
                'schema' => self::schema([
                    'status' => self::enumeration(['pending', 'picking', 'delayed', 'delivered', 'canceled', 'not_approved', 'approved', 'arrange_shipment', 'ready_to_be_shipped_out', 'not_picked', 'delivering', 'not_delivered', 'audited']),
                    'order_id' => self::identifier('Only shipments of this order.'),
                    'search' => self::text('Tracking id, carrier or order code substring.', 120),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_get_shipment' => [
                'title' => 'Get a shipment',
                'description' => 'One shipment of this store with its order code and its latest history entries. A shipment of another store answers 404 shipment_not_found.',
                'schema' => self::schema([
                    'id' => self::identifier('Shipment id belonging to the authenticated store.'),
                ], ['id']),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_delete_shipment' => [
                'title' => 'Delete a shipment',
                'description' => 'Permanently delete one shipment of this store, the dashboard\'s delete action. The order, its items and its payment stay untouched; the API refuses without confirm_delete=true, which is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Shipment id belonging to the authenticated store.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_delete_return' => [
                'title' => 'Delete a return request',
                'description' => 'Permanently delete one return request of this store, the dashboard\'s delete action. Its order, items and refunds stay as they are; the API refuses without confirm_delete=true, which is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Return request id belonging to the authenticated store.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_delete_order' => [
                'title' => 'Delete order',
                'description' => 'Permanently delete one finished order of this store: its items, histories, shipment, invoice and payment go with it and its products are restocked. Refused while order deletion is disabled in the ecommerce or marketplace settings, for an unfinished order, and without confirm_delete=true, which is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_update_order' => [
                'title' => 'Update order notes',
                'description' => 'Write the two note fields of the order edit form: description (shown to the customer in the order history) and private_notes (staff only). Only supplied fields change and the others keep their value; no field of this endpoint can change items, totals or status. Refused with 422 nothing_to_update when neither field is supplied.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'description' => self::text('Order note stored on the order.', 400, 0, true),
                    'private_notes' => self::text('Private staff note stored on the order.', 1000, 0, true),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_confirm_order' => [
                'title' => 'Confirm order',
                'description' => 'Mark an order of this store as confirmed; a pending order moves to processing. The confirmation email is attempted and reported in email_sent. Confirming twice answers 422 order_already_confirmed.',
                'schema' => self::schema(['id' => self::identifier('Order id belonging to the authenticated store.')], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_cancel_order' => [
                'title' => 'Cancel order',
                'description' => 'Cancel an order that is still pending or processing. This restocks its products, cancels a pending payment and notifies the customer; a payment already completed is left untouched and nothing is refunded. The API refuses without confirm_cancel=true; that flag is never set automatically. Shipped or delivered orders answer 422 order_not_cancelable.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'confirm_cancel' => self::flag('Set true only after a human explicitly approved this cancellation.'),
                    'reason' => self::enumeration([
                        'change-mind',
                        'found-better-price',
                        'out-of-stock',
                        'shipping-delays',
                        'incorrect-address',
                        'out-of-service-area',
                        'customer-requested',
                        'not-as-described',
                        'payment-issues',
                        'unforeseen-circumstances',
                        'technical-issues',
                        'other',
                    ]),
                    'reason_description' => self::text('Required when reason is other.', 400, 0, true),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_update_order_address' => [
                'title' => 'Update shipping address',
                'description' => 'Correct the shipping name, phone or address of an order of this store. Only supplied fields change. A cancelled order answers 422 order_not_editable.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'name' => self::text('Recipient name.', 255),
                    'phone' => self::text('', 20),
                    'country' => self::text('', 120, 0, true),
                    'state' => self::text('', 120, 0, true),
                    'city' => self::text('', 120, 0, true),
                    'address' => self::text('', 255),
                    'zip_code' => self::text('', 20, 0, true),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_resend_order_email' => [
                'title' => 'Resend order confirmation email',
                'description' => 'Send the order confirmation email again for an order of this store. The response reports email_sent; false means the template is disabled or the order has no customer email.',
                'schema' => self::schema(['id' => self::identifier('Order id belonging to the authenticated store.')], ['id']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_update_cod_status' => [
                'title' => 'Update cash-on-delivery status',
                'description' => 'Record whether cash on delivery was collected for the shipment of an order in this store. completed also marks the order payment completed, so only use it when the cash was actually received. The order needs a shipment first.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'status' => self::enumeration(['pending', 'completed'], 'completed confirms the order payment.'),
                ], ['id', 'status']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_list_returns' => [
                'title' => 'List return requests',
                'description' => 'Paginated return requests opened against this store, newest first. Filter with status. Customer email is never returned.',
                'schema' => self::schema([
                    'status' => self::enumeration(['pending', 'processing', 'completed', 'canceled']),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_get_return' => [
                'title' => 'Get return request',
                'description' => 'One return request of this store with its returned items. A request from another store answers 404.',
                'schema' => self::schema(['id' => self::identifier('Return request id owned by the authenticated store.')], ['id']),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_update_return' => [
                'title' => 'Update return request status',
                'description' => 'Move a return request of this store to another status. completed restocks the returned items and the customer is notified; completed and canceled are terminal, so a further change answers 422 return_status_locked.',
                'schema' => self::schema([
                    'id' => self::identifier('Return request id owned by the authenticated store.'),
                    'return_status' => self::enumeration(['pending', 'processing', 'completed', 'canceled']),
                    'description' => self::text('Shown to the customer in the status email.', 400, 0, true),
                ], ['id', 'return_status']),
                'ability' => ['vendor:write', 'vendor:orders'],
                'annotations' => $write,
            ],
            'vendor_list_revenues' => [
                'title' => 'List revenues',
                'description' => 'Paginated revenue rows for this vendor with amount/fee/subtotal totals for the filtered range.',
                'schema' => self::schema([
                    'from' => self::text('Start date (YYYY-MM-DD).'),
                    'to' => self::text('End date (YYYY-MM-DD).'),
                    'type' => self::text('', 60),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:payouts'],
                'annotations' => $read,
            ],
            'vendor_list_withdrawals' => [
                'title' => 'List withdrawals',
                'description' => 'Paginated withdrawal requests of this vendor. Bank account details and proof images are never returned.',
                'schema' => self::schema([
                    'status' => self::enumeration(['pending', 'processing', 'completed', 'canceled', 'refused']),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:payouts'],
                'annotations' => $read,
            ],
            'vendor_request_withdrawal' => [
                'title' => 'Request a withdrawal',
                'description' => 'Create a pending withdrawal request from this vendor wallet. The configured fee is added to the amount and the whole total is deducted from the balance immediately; an administrator still approves the payout. Requests beyond the available balance answer 422 insufficient_balance.',
                'schema' => self::schema([
                    'amount' => ['type' => 'number', 'minimum' => 1, 'description' => 'Amount to withdraw, before the marketplace fee.'],
                    'description' => self::text('', 400),
                ], ['amount']),
                'ability' => ['vendor:write', 'vendor:payouts'],
                'annotations' => $write,
            ],
            'vendor_get_withdrawal' => [
                'title' => 'Get withdrawal',
                'description' => 'One withdrawal request of this vendor with its amount, fee, balance and status. Bank account details and proof images are never returned.',
                'schema' => self::schema(['id' => self::identifier('Withdrawal id of the authenticated vendor.')], ['id']),
                'ability' => ['vendor:read', 'vendor:payouts'],
                'annotations' => $read,
            ],
            'vendor_update_withdrawal' => [
                'title' => 'Edit or cancel a withdrawal',
                'description' => 'Change the note of a pending withdrawal request, or cancel it with cancel=true. Cancelling only marks the request cancelled; the reserved amount is released by the administrator, exactly as in the vendor dashboard. A request that is no longer pending answers 422 withdrawal_not_pending.',
                'schema' => self::schema([
                    'id' => self::identifier('Withdrawal id of the authenticated vendor.'),
                    'cancel' => self::flag('true cancels a pending request.'),
                    'description' => self::text('', 400, 0, true),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:payouts'],
                'annotations' => $write,
            ],
            'vendor_list_attributes' => [
                'title' => 'List product attributes',
                'description' => 'Attribute sets and their values that products on this platform can use. The value ids are the only legal attribute_ids for vendor_manage_variations.',
                'schema' => self::schema(),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_list_tags' => [
                'title' => 'List product tags',
                'description' => 'Paginated product tags of the platform. Filter with search (tag name).',
                'schema' => self::schema([
                    'search' => self::text('', 120),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_set_product_tags' => [
                'title' => 'Set product tags',
                'description' => 'Replace the whole tag list of one product of this store. A name that does not exist yet is created. Send an empty list to clear every tag.',
                'schema' => self::schema([
                    'id' => self::identifier('Product id owned by the authenticated store.'),
                    'tags' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'maxLength' => 120],
                        'maxItems' => 20,
                    ],
                ], ['id', 'tags']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_set_product_relations' => [
                'title' => 'Set related, up-sell and cross-sell products',
                'description' => 'Replace the related, up-sell or cross-sell list of one product of this store. Every id must be another non-variation product of the same store. A list that is not supplied is left unchanged; an empty array clears that list.',
                'schema' => self::schema([
                    'id' => self::identifier('Product id owned by the authenticated store.'),
                    'related_ids' => self::identifiers('Products shown as "related products" on the product page.'),
                    'up_sale_ids' => self::identifiers('Products offered as an up-sell.'),
                    'cross_sale_ids' => self::identifiers('Products offered as a cross-sell at checkout.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_coupons' => [
                'title' => 'List coupons',
                'description' => 'Paginated coupons of this store with their usage. Filters: search (code or title), active (currently usable only).',
                'schema' => self::schema([
                    'search' => self::text('', 120),
                    'active' => self::flag('true = only coupons usable right now.'),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_create_coupon' => [
                'title' => 'Create coupon',
                'description' => 'Create a coupon code for this store. type_option=amount discounts a fixed amount, type_option=percentage discounts up to 100 percent. The code is unique platform-wide. Coupons never stack with promotions.',
                'schema' => self::schema([
                    'code' => self::text('The code the customer types, e.g. EID25.', 20, 1),
                    'title' => self::text('Internal label.', 120),
                    'value' => ['type' => 'number', 'minimum' => 0, 'description' => 'Amount or percentage, matching type_option.'],
                    'type_option' => self::enumeration(['amount', 'percentage']),
                    'quantity' => self::number(1, null, 'integer', true),
                    'start_date' => self::text('e.g. 2026-11-21 00:00:00', 0, 0, true),
                    'end_date' => self::text('e.g. 2026-11-30 23:59:59', 0, 0, true),
                    'description' => self::text('', 1000, 0, true),
                ], ['code', 'value', 'type_option']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_generate_coupon_code' => [
                'title' => 'Generate a coupon code',
                'description' => 'Generate a twelve-character uppercase coupon code that no coupon on the platform uses yet, the vendor dashboard\'s "generate" button. Nothing is saved until the code is used to create a coupon, and each call returns a different code.',
                'schema' => self::schema(),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $action,
            ],
            'vendor_delete_coupon' => [
                'title' => 'Delete coupon',
                'description' => 'Permanently delete one coupon of this store. The API refuses without confirm_delete=true; that flag is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Coupon id owned by the authenticated store.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_specification_groups' => [
                'title' => 'List specification groups',
                'description' => 'Paginated specification groups owned by this vendor, with how many attributes each one holds. These are the groups a specification table can order.',
                'schema' => self::schema($pagination),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_create_specification_group' => [
                'title' => 'Create specification group',
                'description' => 'Create a specification group for this vendor, such as "Display". A group is the heading that holds the attributes shown on a product page.',
                'schema' => self::schema([
                    'name' => self::text('Group heading, e.g. Display.', 250, 1),
                    'description' => self::text('', 400, 0, true),
                ], ['name']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_update_specification_group' => [
                'title' => 'Update specification group',
                'description' => 'Rename a specification group of this vendor or change its description. Only supplied fields change; a group of another vendor answers 404.',
                'schema' => self::schema([
                    'id' => self::identifier('Specification group id owned by the authenticated vendor.'),
                    'name' => self::text('', 250),
                    'description' => self::text('', 400, 0, true),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_delete_specification_group' => [
                'title' => 'Delete specification group',
                'description' => 'Permanently delete a specification group of this vendor together with every attribute inside it. The API refuses without confirm_delete=true; that flag is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Specification group id owned by the authenticated vendor.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_specification_attributes' => [
                'title' => 'List specification attributes',
                'description' => 'Paginated specification attributes owned by this vendor with their type, options and default value. Filter with group_id.',
                'schema' => self::schema([
                    'group_id' => self::identifier('Only attributes of this group.'),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_create_specification_attribute' => [
                'title' => 'Create specification attribute',
                'description' => 'Add an attribute to a specification group of this vendor. type=select or type=radio needs options: send plain labels and an id is generated for each. group_id must be one of this vendor groups.',
                'schema' => self::schema([
                    'group_id' => self::identifier('Specification group id owned by the authenticated vendor.'),
                    'name' => self::text('Attribute label, e.g. Panel type.', 250, 1),
                    'type' => self::enumeration(['text', 'textarea', 'select', 'checkbox', 'radio']),
                    'default_value' => self::text('', 250, 0, true),
                    'options' => self::specificationOptions(),
                ], ['group_id', 'name', 'type']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_update_specification_attribute' => [
                'title' => 'Update specification attribute',
                'description' => 'Change the group, name, type, default value or options of a specification attribute of this vendor. Only supplied fields change. Switching to select or radio without stored options answers 422 options_required.',
                'schema' => self::schema([
                    'id' => self::identifier('Specification attribute id owned by the authenticated vendor.'),
                    'group_id' => self::identifier('Move the attribute to this group of the same vendor.'),
                    'name' => self::text('', 250),
                    'type' => self::enumeration(['text', 'textarea', 'select', 'checkbox', 'radio']),
                    'default_value' => self::text('', 250, 0, true),
                    'options' => self::specificationOptions(),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_delete_specification_attribute' => [
                'title' => 'Delete specification attribute',
                'description' => 'Permanently delete one specification attribute of this vendor and detach it from every product. The API refuses without confirm_delete=true; that flag is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Specification attribute id owned by the authenticated vendor.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_specification_tables' => [
                'title' => 'List specification tables',
                'description' => 'Paginated specification tables owned by this vendor, each with its ordered groups. A table is what a product page renders as its specification block.',
                'schema' => self::schema($pagination),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_create_specification_table' => [
                'title' => 'Create specification table',
                'description' => 'Create a specification table of this vendor and attach groups to it. Every group id must belong to this vendor; order maps a group id to its position, otherwise the list position is used.',
                'schema' => self::schema([
                    'name' => self::text('Table name, e.g. Phone specifications.', 250, 1),
                    'description' => self::text('', 400, 0, true),
                    'groups' => self::identifiers('Specification groups of this vendor, in display order.'),
                    'order' => self::specificationOrder(),
                ], ['name']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_update_specification_table' => [
                'title' => 'Update specification table',
                'description' => 'Rename a specification table of this vendor, change its description or replace its group list. Only supplied fields change; an empty groups list clears the table.',
                'schema' => self::schema([
                    'id' => self::identifier('Specification table id owned by the authenticated vendor.'),
                    'name' => self::text('', 250),
                    'description' => self::text('', 400, 0, true),
                    'groups' => self::identifiers('Specification groups of this vendor, in display order.'),
                    'order' => self::specificationOrder(),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_delete_specification_table' => [
                'title' => 'Delete specification table',
                'description' => 'Permanently delete a specification table of this vendor. Its groups and attributes are kept; only the table and its ordering are removed. The API refuses without confirm_delete=true; that flag is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Specification table id owned by the authenticated vendor.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_export_products' => [
                'title' => 'Export products',
                'description' => 'The store catalogue as editable rows, ready to be sent back to vendor_import_products. Filters: search, status, stock_status, updated_since. The column order is returned in the response so an export can be edited without guessing.',
                'schema' => self::schema([
                    'search' => self::text('Matches product name or sku.', 120),
                    'status' => self::enumeration(['published', 'draft', 'pending']),
                    'stock_status' => self::enumeration(['in_stock', 'out_of_stock', 'on_backorder']),
                    'updated_since' => self::text('Only rows changed on or after this date (YYYY-MM-DD).', 40),
                    'per_page' => self::number(1, 200, 'integer'),
                    'page' => self::number(1, null, 'integer'),
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_import_products' => [
                'title' => 'Import products',
                'description' => 'Create or update up to 200 products in one call. A row matches an existing product by id or sku; a row that matches nothing is created and must carry a name and sku. Rows arrive as JSON (products) or as the CSV text vendor_download_product_template returns, and vendor_validate_import_products reports the same row errors before anything is written. Dry run by default — nothing is written until dry_run=false is sent together with confirm_write=true, after a human approved the import. Columns held by product variations are reported in ignored_fields rather than written. Rows are written independently: a 200 response can contain created, updated and failed rows together, so read summary and data instead of assuming the batch succeeded, and when every row fails the call answers 422 import_failed. A row with an invalid or empty value (name, price, quantity, sale_type, status, stock_status) fails as invalid_row with the field errors; it never blanks the stored value. A dry run reports warnings when the shared sale rules would clear a sale the row asks for.',
                'schema' => self::schema([
                    'products' => [
                        'type' => 'array',
                        'minItems' => 1,
                        'maxItems' => 200,
                        'description' => 'Product rows to write.',
                        'items' => self::schema([
                            'id' => self::identifier('Existing product id in this store. Takes precedence over sku.'),
                            'sku' => self::text('Stock code: the match key when id is absent, and how later imports find the row.', 255),
                            'name' => self::text('Required when the row creates a product.', 255),
                            'description' => self::text('', 0, 0, true),
                            'price' => self::number(0, null, 'number', true),
                            'sale_price' => self::number(0, null, 'number', true),
                            'sale_type' => self::number(0, 1, 'integer', true),
                            'quantity' => self::number(0, null, 'integer', true),
                            'status' => self::enumeration(['published', 'draft', 'pending']),
                            'stock_status' => self::enumeration(['in_stock', 'out_of_stock', 'on_backorder']),
                            'with_storehouse_management' => self::flag(),
                            'barcode' => self::text('', 255, 0, true),
                            'weight' => self::number(0, null, 'number', true),
                        ]),
                    ],
                    'csv' => self::text('The filled template as CSV text. Use it instead of products; the header row is required.', 2000000, 0, true),
                    'dry_run' => self::flag('Defaults to true: report what would change and write nothing.'),
                    'confirm_write' => self::flag('Required, together with dry_run=false, only after a human approved the import.'),
                ], []),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_download_product_template' => [
                'title' => 'Download the product import template',
                'description' => 'The panel\'s download-example route: a csv with the header row and one example row, ready to be filled in and sent to vendor_validate_import_products and then vendor_import_products. The panel also streams xlsx; a tool result is text, so only csv is returned and format=xlsx answers 422 format_not_supported.',
                'schema' => self::schema([
                    'format' => self::enumeration(['csv']),
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_validate_import_products' => [
                'title' => 'Validate a product import without writing',
                'description' => 'The panel\'s validate step: runs the imported rows through the import\'s own planner and reports, per row, whether it would be created, updated or why it would fail (invalid cell, missing sku/name, duplicate sku in the batch, unknown id, ambiguous sku). It always writes nothing, so it has no dry_run switch, and its rules are the import\'s rules: a row reported clean here imports clean there.',
                'schema' => self::schema([
                    'products' => [
                        'type' => 'array',
                        'maxItems' => 200,
                        'description' => 'Product rows to check, in the import format.',
                        'items' => self::schema([
                            'id' => self::identifier('Existing product id in this store. Takes precedence over sku.'),
                            'sku' => self::text('Stock code: the match key when id is absent.', 255),
                            'name' => self::text('Required when the row creates a product.', 255),
                            'description' => self::text('', 0, 0, true),
                            'price' => self::number(0, null, 'number', true),
                            'sale_price' => self::number(0, null, 'number', true),
                            'sale_type' => self::number(0, 1, 'integer', true),
                            'quantity' => self::number(0, null, 'integer', true),
                            'status' => self::enumeration(['published', 'draft', 'pending']),
                            'stock_status' => self::enumeration(['in_stock', 'out_of_stock', 'on_backorder']),
                            'with_storehouse_management' => self::flag(),
                            'barcode' => self::text('', 255, 0, true),
                            'weight' => self::number(0, null, 'number', true),
                        ]),
                    ],
                    'csv' => self::text('The filled template as CSV text. Use it instead of products; the header row is required.', 2000000, 0, true),
                ], []),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_subscription_plans' => [
                'title' => 'List subscription plans',
                'description' => 'The published subscription plans a vendor can buy, with price, duration and the quota options each plan grants.',
                'schema' => self::schema(),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_list_subscription_invoices' => [
                'title' => 'List subscription invoices',
                'description' => 'Paginated billing history of this vendor subscription charges: code, totals, tax, status and paid date. The dashboard serves the same rows as a PDF; a file cannot travel over MCP, so the invoice is returned as data.',
                'schema' => self::schema([
                    'status' => self::enumeration(['pending', 'paid', 'cancelled']),
                    'from' => self::text('Only invoices created on or after this date (YYYY-MM-DD).', 40),
                    'to' => self::text('Only invoices created on or before this date (YYYY-MM-DD).', 40),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_get_subscription_invoice' => [
                'title' => 'Get subscription invoice',
                'description' => 'One subscription invoice of this vendor with its amounts, tax and the billing block snapshotted when it was issued.',
                'schema' => self::schema(['id' => self::identifier('Subscription invoice id for the authenticated vendor.')], ['id']),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_list_reviews' => [
                'title' => 'List product reviews',
                'description' => 'Paginated reviews of this store products with star rating, comment and moderation status. Filters: product_id, status, star. Customer email is never returned.',
                'schema' => self::schema([
                    'product_id' => self::identifier('Only reviews of this product.'),
                    'status' => self::enumeration(['published', 'pending', 'draft']),
                    'star' => self::number(1, 5, 'integer'),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_list_messages' => [
                'title' => 'List customer messages',
                'description' => 'Paginated messages customers sent to this store, newest first. The body is shortened in the list; use vendor_get_message for the full text.',
                'schema' => self::schema([
                    'search' => self::text('Matches name, email or message body.', 120),
                    ...$pagination,
                ]),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_get_message' => [
                'title' => 'Get customer message',
                'description' => 'One message of this store with its full body.',
                'schema' => self::schema(['id' => self::identifier('Message id owned by the authenticated store.')], ['id']),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_delete_message' => [
                'title' => 'Delete customer message',
                'description' => 'Permanently delete one message of this store. The API refuses without confirm_delete=true; that flag is never set automatically.',
                'schema' => self::schema([
                    'id' => self::identifier('Message id owned by the authenticated store.'),
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['id']),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_bulk_delete' => [
                'title' => 'Bulk delete table rows',
                'description' => 'Delete many rows at once, like the panel\'s own checkboxes plus its delete-many modal. table is products, coupons or messages; only rows of this store are deleted, and an id from another store is reported in skipped instead of being touched. The request is refused with 422 bulk_action_confirmation_required without confirm_delete=true, which is never set automatically. Responses report deleted and skipped ids; when no id belongs to the store the answer is 404 bulk_action_none_found.',
                'schema' => self::schema([
                    'table' => self::enumeration(['products', 'coupons', 'messages'], 'Vendor table whose rows are deleted.'),
                    'ids' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer', 'minimum' => 1],
                        'minItems' => 1,
                        'maxItems' => 100,
                        'description' => 'Ids of rows owned by the authenticated store.',
                    ],
                    'confirm_delete' => self::flag('Set true only after a human explicitly approved this delete.'),
                ], ['table', 'ids']),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_subscribe_to_plan' => [
                'title' => 'Buy a subscription plan',
                'description' => 'Start a subscription for this vendor. A free plan is activated immediately; payment_method=balance charges the vendor wallet; a gateway method answers with checkout_url, the page the vendor must open to pay. Nothing is charged until the gateway confirms. The request is refused without confirm_purchase=true, and while a previous request is still awaiting payment or approval. Read vendor_list_subscription_plans first: the plan_id must be a published plan.',
                'schema' => self::schema([
                    'plan_id' => self::identifier('Published plan id from vendor_list_subscription_plans.'),
                    'payment_method' => self::text('balance, or a gateway key such as cod, bank_transfer, sslcommerz. Omit only for a free plan.', 60),
                    'auto_renew' => self::flag('Renew this plan automatically when it ends.'),
                    'confirm_purchase' => self::flag('Set true only after a human approved this purchase.'),
                    'billing_save_address' => self::flag('Store the billing block as the vendor default address.'),
                    'billing_name' => self::text('', 255),
                    'billing_email' => self::text('', 255),
                    'billing_phone' => self::text('', 20),
                    'billing_address' => self::text('', 255),
                    'billing_country' => self::text('', 120),
                    'billing_state' => self::text('', 120),
                    'billing_city' => self::text('', 120),
                    'billing_zip_code' => self::text('', 20),
                    'billing_tax_id' => self::text('', 60),
                ], ['plan_id', 'confirm_purchase']),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_set_subscription_auto_renew' => [
                'title' => 'Set subscription auto-renew',
                'description' => 'Turn automatic renewal of the current subscription on or off. Only the flag changes: the plan, its dates and its price stay as they are, and no payment is taken. A vendor without an active subscription answers 422 no_active_subscription.',
                'schema' => self::schema([
                    'auto_renew' => self::flag('true renews automatically when the paid period ends.'),
                ], ['auto_renew']),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_cancel_subscription' => [
                'title' => 'Cancel subscription',
                'description' => 'Cancel the current subscription immediately, exactly as the dashboard does. The remaining period is not refunded and nothing is prorated, so the API refuses without confirm_cancel=true; that flag is never set automatically. A vendor without an active subscription answers 422 no_active_subscription.',
                'schema' => self::schema([
                    'confirm_cancel' => self::flag('Set true only after a human approved cancelling the subscription.'),
                ], ['confirm_cancel']),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_generate_product_versions' => [
                'title' => 'Generate product versions',
                'description' => 'Create every combination of the supplied attribute values as versions of one configurable product of this store. Prices and SKUs are derived by the platform from the parent product. A product that already has versions answers 422 versions_exist; delete them first or use vendor_manage_variations.',
                'schema' => self::schema([
                    'id' => self::identifier('Configurable product id owned by the authenticated store.'),
                    'attributes' => self::identifiers('Attribute value ids from vendor_list_attributes.'),
                ], ['id', 'attributes']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_update_product_versions' => [
                'title' => 'Save several product versions',
                'description' => 'Write several versions of one product in one call, keyed by version id, exactly as the dashboard version grid does. Only fields a version owns are written (price, sale price, sale window, sku, barcode, quantity, stock status, weight and dimensions, images). If any id does not belong to the product nothing is written and the call answers 422 version_not_found with unknown_ids.',
                'schema' => self::schema([
                    'id' => self::identifier('Configurable product id owned by the authenticated store.'),
                    'versions' => [
                        'type' => 'object',
                        'description' => 'Map of version id to the fields to save.',
                        'additionalProperties' => self::schema([
                            'price' => self::number(0),
                            'sale_price' => self::number(0, null, 'number', true),
                            'sale_type' => self::enumeration([0, 1]),
                            'start_date' => self::text('e.g. 2026-11-21 00:00:00', 0, 0, true),
                            'end_date' => self::text('e.g. 2026-11-30 23:59:59', 0, 0, true),
                            'sku' => self::text('', 150, 0, true),
                            'barcode' => self::text('', 150, 0, true),
                            'quantity' => self::number(0, null, 'integer', true),
                            'stock_status' => $stockStatus,
                            'with_storehouse_management' => self::flag(),
                            'weight' => self::number(0),
                            'length' => self::number(0),
                            'wide' => self::number(0),
                            'height' => self::number(0),
                            'images' => [
                                'type' => 'array',
                                'items' => ['type' => 'string', 'maxLength' => 255],
                                'maxItems' => 20,
                            ],
                        ]),
                    ],
                ], ['id', 'versions']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_get_order_document' => [
                'title' => 'Get an order document',
                'description' => 'Download one document of an order in this store: the invoice PDF, the shipping label PDF, or the customer payment proof image. A file cannot travel as a file over MCP, so the bytes are returned base64 encoded with file_name, mime_type and size; decode content before writing it. Documents above 8 MB answer 422 document_too_large instead of being truncated.',
                'schema' => self::schema([
                    'id' => self::identifier('Order id belonging to the authenticated store.'),
                    'document' => self::enumeration(['invoice', 'shipping_label', 'payment_proof']),
                ], ['id', 'document']),
                'ability' => ['vendor:read', 'vendor:orders'],
                'annotations' => $read,
            ],
            'vendor_get_language_settings' => [
                'title' => 'Get vendor language',
                'description' => 'The language this vendor has chosen, plus every locale the platform has installed and whether it is multilingual at all. The dashboard stores the same value as customer metadata.',
                'schema' => self::schema(),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
            'vendor_update_language_settings' => [
                'title' => 'Set vendor language',
                'description' => 'Choose the locale this vendor sees its dashboard in. locale must be one of the keys vendor_get_language_settings returns; a locale the platform has not installed is refused with a validation error rather than stored.',
                'schema' => self::schema([
                    'locale' => self::text('Locale key, e.g. en or bn.', 20, 1),
                ], ['locale']),
                'ability' => ['vendor:write'],
                'annotations' => $write,
            ],
            'vendor_upload_media' => [
                'title' => 'Upload an image',
                'description' => 'Store an image in this store media library and get back its url, ready to use as product image or store logo. content is the base64 encoded file, optionally with a data: prefix. Only jpg, jpeg, png, webp and gif up to 5 MB are accepted: the bytes are validated server-side and the declared type is never trusted.',
                'schema' => self::schema([
                    'filename' => self::text('File name including extension, e.g. main.jpg.', 120, 1),
                    'content' => self::text('Base64 encoded bytes of the image.'),
                    'folder' => self::text('Media folder. Defaults to the store upload folder.', 120),
                ], ['filename', 'content']),
                'ability' => ['vendor:write', 'vendor:products'],
                'annotations' => $write,
            ],
            'vendor_list_media' => [
                'title' => 'Browse the media library',
                'description' => 'Paginated files of this store\'s media library, the folder every vendor upload is written to, with the subfolders that hold files. Filters: folder (a subfolder of the store folder), search (file name). Files of other stores are never listed.',
                'schema' => self::schema([
                    'folder' => self::text('Subfolder of the store upload folder, e.g. products.', 190),
                    'search' => self::text('File name substring.', 120),
                    'per_page' => self::number(1, 100, 'integer'),
                    'page' => self::number(1, null, 'integer'),
                ]),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_get_media' => [
                'title' => 'Get a media file',
                'description' => 'One file of this store\'s media library by id: name, url, mime type, size, folder and upload time. A file of another store answers 404 media_not_found.',
                'schema' => self::schema([
                    'id' => self::identifier('Media file id belonging to the authenticated store.'),
                ], ['id']),
                'ability' => ['vendor:read', 'vendor:products'],
                'annotations' => $read,
            ],
            'vendor_get_revenue_chart' => [
                'title' => 'Revenue chart',
                'description' => 'The vendor dashboard revenue chart: one point per day for the selected range, one series per currency, credit revenues added and debit revenues subtracted, with the series total. Defaults to the last 30 days.',
                'schema' => self::schema([
                    'date_from' => self::text('Start date (YYYY-MM-DD). Defaults to 30 days ago.'),
                    'date_to' => self::text('End date (YYYY-MM-DD). Defaults to today.'),
                ]),
                'ability' => ['vendor:read'],
                'annotations' => $read,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function productFields(): array
    {
        return [
            'sku' => self::text('', 255),
            'description' => self::text(),
            'content' => self::text(),
            'status' => self::enumeration(['published', 'draft', 'pending']),
            'price' => self::number(0),
            'sale_price' => self::number(0, null, 'number', true),
            'sale_type' => self::enumeration([0, 1], '0 = no sale, 1 = sale.'),
            'start_date' => self::text('e.g. 2026-11-21 00:00:00', 0, 0, true),
            'end_date' => self::text('e.g. 2026-11-30 23:59:59', 0, 0, true),
            'quantity' => self::number(0, null, 'integer'),
            'stock_status' => self::enumeration(['in_stock', 'out_of_stock', 'on_backorder']),
            'with_storehouse_management' => self::flag(),
            'allow_checkout_when_out_of_stock' => self::flag(),
            'weight' => self::number(0),
            'length' => self::number(0),
            'wide' => self::number(0),
            'height' => self::number(0),
            'image' => self::text('', 255),
            'images' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'maxLength' => 255],
                'maxItems' => 20,
            ],
            'video_media' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'maxLength' => 2048],
                'maxItems' => 10,
                'description' => 'Video URLs or media paths, stored as the product gallery videos.',
            ],
            'barcode' => self::text('', 255),
            'slug' => self::text('', 255),
            'cost_per_item' => self::number(0, null, 'number', true),
            'tax_id' => self::number(1, null, 'integer', true),
            'price_includes_tax' => self::flag('Whether the stored price already includes tax.'),
            'minimum_order_quantity' => self::number(1, null, 'integer', true),
            'maximum_order_quantity' => self::number(1, null, 'integer', true),
        ];
    }

    /**
     * Options of a specification attribute: either a plain label or a pair that
     * keeps the id of an existing option.
     *
     * @return array<string, mixed>
     */
    protected static function specificationOptions(): array
    {
        return [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'id' => [
                        'type' => ['string', 'null'],
                        'maxLength' => 20,
                        'description' => 'Keep the id to edit an existing option; omit it to create a new one.',
                    ],
                    'value' => self::text('The label the vendor picks.', 250, 1),
                ],
                'required' => ['value'],
                'additionalProperties' => false,
            ],
            'maxItems' => 100,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function specificationOrder(): array
    {
        return [
            'type' => 'object',
            'description' => 'Group id to display position. Groups without an entry keep their list position.',
            'additionalProperties' => ['type' => 'integer', 'minimum' => 0],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function storeFields(): array
    {
        return [
            'name' => self::text('', 255, 1),
            'description' => self::text(),
            'content' => self::text(),
            'email' => ['type' => 'string', 'format' => 'email', 'maxLength' => 255],
            'phone' => self::text('', 20),
            'address' => self::text('', 255),
            'country' => self::text('', 120),
            'state' => self::text('', 120),
            'city' => self::text('', 120),
            'zip_code' => self::text('', 20),
            'company' => self::text('', 255),
            'logo' => self::text('', 255),
            'logo_square' => self::text('', 255),
            'cover_image' => self::text('', 255),
            'vacation_mode' => self::flag(),
            'vacation_message' => self::text('', 500),
        ];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  array<int, string>  $required
     * @return array<string, mixed>
     */
    protected static function schema(array $properties = [], array $required = []): array
    {
        $schema = [
            'type' => 'object',
            // An empty properties map must serialise as {} rather than [].
            'properties' => $properties === [] ? (object) [] : $properties,
            'additionalProperties' => false,
        ];

        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function text(string $description = '', int $maxLength = 0, int $minLength = 0, bool $nullable = false): array
    {
        $schema = ['type' => $nullable ? ['string', 'null'] : 'string'];

        if ($maxLength > 0) {
            $schema['maxLength'] = $maxLength;
        }

        if ($minLength > 0) {
            $schema['minLength'] = $minLength;
        }

        if ($description !== '') {
            $schema['description'] = $description;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function number(float $min = 0, ?float $max = null, string $type = 'number', bool $nullable = false): array
    {
        $schema = ['type' => $nullable ? [$type, 'null'] : $type, 'minimum' => $min];

        if ($max !== null) {
            $schema['maximum'] = $max;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function flag(string $description = ''): array
    {
        $schema = ['type' => 'boolean'];

        if ($description !== '') {
            $schema['description'] = $description;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function identifier(string $description): array
    {
        return ['type' => 'integer', 'minimum' => 1, 'description' => $description];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function identifiers(string $description): array
    {
        return [
            'type' => 'array',
            'items' => ['type' => 'integer', 'minimum' => 1],
            'maxItems' => 20,
            'description' => $description,
        ];
    }

    /**
     * @param  array<int, int|string>  $values
     * @return array<string, mixed>
     */
    protected static function enumeration(array $values, string $description = ''): array
    {
        $schema = ['enum' => $values, 'type' => is_int($values[0] ?? null) ? 'integer' : 'string'];

        if ($description !== '') {
            $schema['description'] = $description;
        }

        return $schema;
    }
}
