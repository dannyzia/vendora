# MCP Admin API — Contract (v1)

Isolated, audit-friendly JSON API for an external Admin MCP server.

- Base path: `/api/v1/admin-mcp`
- Content type: `application/json` (the API forces JSON negotiation)
- No cookies, no CSRF, no session. Every request is authenticated by a Sanctum bearer token.
- Writes exist for inventory, pricing, products, product variations, orders and shipments, marketplace stores
  and withdrawals, the media library, the registry-driven generic CRUD in §5, and the Platform Admin surface in
  §7. Every write is whitelisted field-by-field, dry-run by default, idempotent and audited.
- §7 (settings, appearance, plugins, maintenance, cache/backups, languages, users/roles/tokens) requires a token
  minted with `mcp:system` on top of the method ability, so a catalog token can never reach it.

## 1. Authentication

Every request must send:

```
Authorization: Bearer <sanctum-token>
Accept: application/json
```

Mint a token with:

```bash
php artisan mcp-admin:token admin@example.com \
  --name=mcp-admin \
  --abilities=mcp:read,mcp:write \
  --days=30 \
  [--allow-super-admin] \
  [--revoke-existing]
```

- Tokens **always** have an explicit expiry (`--days`, default 30).
- Super Admin accounts are refused unless `--allow-super-admin` is passed.
- Allowed abilities are `mcp:read`, `mcp:write`, `mcp:delete` and `mcp:system`. Anything else is rejected by
  the command. `mcp:delete` is required for `DELETE` requests.
- `mcp:system` gates every endpoint in §7. A platform token needs **all four** abilities:
  `--abilities=mcp:system,mcp:read,mcp:write,mcp:delete`. A catalog token must never carry `mcp:system`, and a
  system token still needs the method ability (a GET also needs `mcp:read`, a DELETE also needs `mcp:delete`).

### Middleware pipeline (in order)

1. `ForceJsonResponse` — sets `Accept: application/json`.
2. `auth:sanctum` — bearer token authentication.
3. `EnsureAdminSanctumUser` — principal must be `Botble\ACL\Models\User`; Customer tokens receive `403`.
4. `EnsureAdminAbility` — GET requires `mcp:read`; POST/PATCH/PUT require `mcp:write`; DELETE requires `mcp:delete`.
5. `EnsureAdminPermission` — `isSuperUser()` or the route's Botble permission flag.
6. Named rate limiters — `mcp-admin-read` (60/min per admin ID), `mcp-admin-write` (15/min per admin ID).

Every `/system/*` route additionally runs `EnsureSystemAbility`, which requires `mcp:system` **and** the method
ability from step 4. It replaces `EnsureAdminAbility` on those routes; the Botble permission check still runs
inside each controller, because the flag depends on the setting group or record.

### Auth error shapes

| Status | `code` | Meaning |
| --- | --- | --- |
| 401 | — | Missing, invalid, revoked, or expired token (Laravel's default `{"message":"Unauthenticated."}`) |
| 403 | `admin_token_required` | A non-admin (e.g. Customer) token |
| 403 | `missing_token_ability` | Token lacks the required ability |
| 403 | `missing_system_ability` | `/system/*` token lacks `mcp:system` (or the method ability next to it) |
| 403 | `missing_admin_permission` | Admin account lacks the Botble permission flag |

```json
{
  "message": "The current token is missing the [mcp:write] ability.",
  "code": "missing_token_ability",
  "required_ability": "mcp:write"
}
```

## 2. Audit trail

Table: `mcp_admin_audit_logs` (owned by this plugin; independent of the `audit-log` plugin).

Every write attempt is recorded, including rejected writes:

- live writes and dry runs (`dry_run` column)
- `403` permission/ability rejections
- `422` validation and business-rule rejections
- `idempotency_key`, `request_id` (`X-Request-Id` header or generated UUID), `mcp_client` (token name),
  `method`, `route`, `target_type`, `target_id`, `before_state`, `after_state`, `http_status`, `ip_address`, `created_at`.

Idempotent replays do **not** create a second audit row and do not re-run the write.

## 3. Read endpoints

All list endpoints return Laravel pagination:

```json
{
  "data": [ ... ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "per_page": 20, "total": 42, "...": "..." }
}
```

`per_page` defaults to 20 and is capped at 50.

### `GET /health`

Ability: `mcp:read`. No extra permission flag.

```json
{
  "data": {
    "status": "ok",
    "admin": {
      "id": 1,
      "email": "admin@example.com",
      "name": "Admin User",
      "is_super_user": false
    },
    "token": {
      "id": 7,
      "name": "mcp-admin",
      "abilities": ["mcp:read", "mcp:write"],
      "expires_at": "2026-12-21T10:00:00+00:00"
    },
    "permissions": {
      "ecommerce": ["ecommerce.report.index", "products.index", "orders.index"],
      "marketplace": ["marketplace.store.index"]
    },
    "rate_limits": { "read_per_minute": 60, "write_per_minute": 15 }
  }
}
```

### `GET /summary`

Permission: `ecommerce.report.index`.

Query: `from` (date, default 30 days ago), `to` (date, default today). `to` must be `after_or_equal:from`.

```json
{
  "data": {
    "from": "2026-10-23T00:00:00+00:00",
    "to": "2026-11-21T23:59:59+00:00",
    "revenue": 12500.5,
    "orders_count": 84,
    "order_statuses": { "pending": 10, "processing": 20, "completed": 50, "canceled": 4 }
  }
}
```

Revenue uses `Order::countRevenueByDateRange()` (completed payments minus refunds).

### `GET /products`

Permission: `products.index`.

Query filters:

| Param | Type | Notes |
| --- | --- | --- |
| `search` | string | matches name or SKU |
| `sku` | string | partial SKU |
| `status` | `published` \| `draft` \| `pending` | `BaseStatusEnum` |
| `store_id` | integer | marketplace store |
| `stock_status` | `in_stock` \| `out_of_stock` \| `on_backorder` | `StockStatusEnum` |
| `is_variation` | boolean | |
| `low_stock_threshold` | integer | requires stock management and `quantity <= threshold` |
| `per_page`, `page` | integer | |

Item shape:

```json
{
  "id": 10,
  "name": "Test product",
  "sku": "SKU-1",
  "description": "Hello world",
  "status": "published",
  "price": 100,
  "sale_price": null,
  "sale_type": 0,
  "start_date": null,
  "end_date": null,
  "quantity": 5,
  "stock_status": "in_stock",
  "with_storehouse_management": true,
  "is_variation": false,
  "store_id": null,
  "image": "products/a.jpg",
  "created_at": "2026-11-20T10:00:00+00:00",
  "updated_at": "2026-11-20T10:00:00+00:00"
}
```

Guarantees: `cost_per_item` is **never** selected or returned. `description` is HTML-stripped and truncated to 200 characters.

### `GET /products/{id}`

Permission: `products.index`.

Adds `variations`:

```json
{
  "data": {
    "id": 10,
    "name": "Test product",
    "variations": [
      {
        "id": 22,
        "variation_id": 5,
        "sku": "SKU-RED",
        "price": 100,
        "sale_price": null,
        "quantity": 3,
        "stock_status": "in_stock",
        "with_storehouse_management": true,
        "is_default": true,
        "store_id": null,
        "attributes": [
          { "id": 1, "title": "Red", "slug": "red", "attribute_set_id": 2 }
        ]
      }
    ]
  }
}
```

`cost_per_item` is excluded here as well.

### `GET /inventory/low-stock`

Permission: `ecommerce.product-inventory.index`.

Query: `threshold` (default 5), `store_id`, `per_page`, `page`.

Returns products with `with_storehouse_management = true` and `quantity <= threshold`, ordered by quantity ascending.

```json
{
  "data": [
    {
      "id": 10,
      "name": "Test product",
      "sku": "SKU-1",
      "quantity": 2,
      "stock_status": "in_stock",
      "with_storehouse_management": true,
      "is_variation": false,
      "store_id": null,
      "updated_at": "2026-11-20T10:00:00+00:00"
    }
  ]
}
```

### `GET /orders`

Permission: `orders.index`.

Query filters: `status` (`OrderStatusEnum`), `payment_status` (`PaymentStatusEnum`), `store_id`, `search`
(order code, customer name or email), `from`, `to`, `per_page`, `page`.

```json
{
  "data": [
    {
      "id": 3,
      "code": "260001",
      "status": "completed",
      "amount": 240,
      "payment_status": "completed",
      "store_id": 1,
      "items_count": 2,
      "customer": { "id": 4, "name": "Jane Doe", "email": "jane@example.com" },
      "created_at": "2026-11-20T10:00:00+00:00"
    }
  ]
}
```

### `GET /orders/{id}`

Permission: `orders.index`.

```json
{
  "data": {
    "id": 3,
    "code": "260001",
    "status": "completed",
    "is_confirmed": true,
    "is_finished": true,
    "amount": 240,
    "sub_total": 200,
    "tax_amount": 10,
    "shipping_amount": 30,
    "discount_amount": 0,
    "coupon_code": null,
    "store_id": 1,
    "customer": { "id": 4, "name": "Jane Doe", "email": "jane@example.com", "phone": "01700000000" },
    "items": [
      { "id": 9, "product_id": 10, "product_name": "Test product", "qty": 2, "price": 100, "total": 200 }
    ],
    "shipping_address": {
      "name": "Jane Doe",
      "email": "jane@example.com",
      "phone": "01700000000",
      "address": "1 Road",
      "city": "Dhaka",
      "state": "Dhaka",
      "country": "BD",
      "zip_code": "1200"
    },
    "shipment": {
      "id": 2,
      "status": "delivered",
      "tracking_id": "TRACK-1",
      "shipping_company_name": "Courier",
      "tracking_link": "https://courier.example/track/1",
      "date_shipped": "2026-11-19T09:00:00+00:00"
    },
    "payment": {
      "id": 6,
      "status": "completed",
      "amount": 240,
      "refunded_amount": 0,
      "currency": "BDT",
      "payment_channel": "cod",
      "created_at": "2026-11-18T09:00:00+00:00"
    },
    "store": { "id": 1, "name": "Vendor Store", "email": "vendor@example.com", "phone": "01711111111", "status": "published" },
    "untrusted_customer_note": "Please call before delivery",
    "created_at": "2026-11-18T09:00:00+00:00",
    "completed_at": "2026-11-20T09:00:00+00:00"
  }
}
```

**Security rule:** customer-supplied text is exposed **only** as `untrusted_customer_note`, plain text,
HTML-stripped and truncated to 500 characters. It must be treated as untrusted data by the MCP server.

### `GET /customers`

Permission: `customers.index`. Query: `search`, `per_page`, `page`.

```json
{
  "data": [
    {
      "id": 4,
      "name": "Jane Doe",
      "email": "jane@example.com",
      "phone": "01700000000",
      "orders_count": 6,
      "created_at": "2026-01-01T10:00:00+00:00"
    }
  ]
}
```

### `GET /stores` (marketplace only)

Permission: `marketplace.store.index`. Route exists only when `is_plugin_active('marketplace')`.

Query: `status` (`published`|`pending`|`blocked`), `search`, `per_page`, `page`.

```json
{
  "data": [
    {
      "id": 1,
      "name": "Vendor Store",
      "email": "vendor@example.com",
      "phone": "01711111111",
      "status": "published",
      "vendor": { "id": 4, "name": "Jane Doe", "email": "jane@example.com" },
      "vendor_info": { "balance": 120.5, "total_fee": 15, "total_revenue": 135.5 },
      "created_at": "2026-01-01T10:00:00+00:00"
    }
  ]
}
```

### `GET /withdrawals` (marketplace only)

Permission: `marketplace.withdrawal.index`. Read-only. Query: `status`, `customer_id`, `per_page`, `page`.

```json
{
  "data": [
    {
      "id": 8,
      "customer": { "id": 4, "name": "Jane Doe", "email": "jane@example.com" },
      "amount": 50,
      "fee": 1,
      "current_balance": 10,
      "currency": "BDT",
      "description": "Payout",
      "payment_channel": "bank_transfer",
      "status": "pending",
      "transaction_id": null,
      "created_at": "2026-11-20T10:00:00+00:00",
      "updated_at": "2026-11-20T10:00:00+00:00"
    }
  ]
}
```

**Critical:** `bank_info` and `images` are never selected, referenced, or returned.

## 4. Write endpoints

Both write endpoints share these rules:

### Required header

```
Idempotency-Key: <opaque unique string, max 120 chars>
```

Missing header → `422`:

```json
{ "message": "The Idempotency-Key header is required for write requests.", "code": "idempotency_key_required" }
```

Live (`dry_run: false`) `2xx` responses are cached for 24 hours, keyed by
`mcp_admin:idem:{admin_id}:{full_request_path}:{idempotency_key}` (the path includes the target id, so
keys never collide across products). A replay returns the cached status/body with
`Idempotency-Replayed: true`, and performs no write, event, or extra audit row.

Dry-run responses and `4xx` errors (including validation, pricing-rule and permission failures)
are **not** cached, so a client can reuse the same Idempotency-Key for the follow-up live request,
e.g. `dry_run: true` → `dry_run: false`, or a `price_drop_confirmation_required` retry with
`confirm_large_change: true`.

### Dry-run default

`dry_run` defaults to `true` unless the JSON body explicitly contains `"dry_run": false`.

Dry-run validates everything and performs **zero** database writes:

```json
{ "dry_run": true, "before": { ... }, "after": { ... } }
```

Live writes run inside `DB::transaction()` with `Product::query()->lockForUpdate()->findOrFail($id)`,
assign only whitelisted attributes, call `$product->save()`, and dispatch
`UpdatedContentEvent(PRODUCT_MODULE_SCREEN_NAME, $request, $product)`.

`StoreProductService::execute()` and `$model->fill($request->all())` are never used.

### `PATCH /products/{id}/inventory`

Permission: `ecommerce.product-inventory.edit`. Ability: `mcp:write`.

Request (at least one field):

```json
{
  "quantity": 25,
  "stock_status": "in_stock",
  "with_storehouse_management": true,
  "dry_run": false
}
```

Validation:

- `quantity`: integer, `>= 0`
- `stock_status`: exactly `in_stock`, `out_of_stock`, or `on_backorder`
- `with_storehouse_management`: boolean
- at least one of the above is required

Dry-run response:

```json
{
  "dry_run": true,
  "before": { "quantity": 5, "stock_status": "in_stock", "with_storehouse_management": true },
  "after": { "quantity": 25, "stock_status": "in_stock", "with_storehouse_management": true }
}
```

Live response (`200`):

```json
{
  "dry_run": false,
  "data": {
    "id": 10,
    "name": "Test product",
    "sku": "SKU-1",
    "quantity": 25,
    "stock_status": "in_stock",
    "with_storehouse_management": true,
    "is_variation": false,
    "store_id": null,
    "updated_at": "2026-11-21T10:00:00+00:00"
  }
}
```

Saving through the model lets `Product::updated` run the default-variation parent sync and dispatch
`ProductQuantityUpdatedEvent` (consumed by `UpdateProductStockStatus`). No manual second sync is performed.

### `PATCH /products/{id}/pricing`

Permission: `ecommerce.product-prices.edit`. Ability: `mcp:write`. **Simple products only in v1.**

Rejected with `422` `configurable_product_pricing_unsupported` when `is_variation = true` or the product
has rows in `variations()`.

Request (at least one field):

```json
{
  "price": 120,
  "sale_price": 99,
  "sale_type": 1,
  "start_date": "2026-11-21 00:00:00",
  "end_date": "2026-11-30 23:59:59",
  "confirm_large_change": false,
  "dry_run": false
}
```

Validation:

- `price`: numeric, `>= 0`
- `sale_price`: nullable numeric, `>= 0`
- `sale_type`: `0` (no sale) or `1` (sale)
- `start_date`: nullable date
- `end_date`: nullable date, `after_or_equal:start_date`
- `confirm_large_change`: boolean

Rules:

- `sale_price > price` → `422` `sale_price_exceeds_price`.
- `sale_type = 0` clears `start_date` and `end_date`.
- Guardrail: if the new `price` or `sale_price` is more than **50%** below the current effective price,
  the request is rejected with `422` `price_drop_confirmation_required` unless
  `confirm_large_change: true`.

```json
{
  "message": "The new price drops more than 50% below the current effective price. Resend with confirm_large_change=true to proceed.",
  "code": "price_drop_confirmation_required",
  "current_effective_price": 100,
  "minimum_allowed_price": 50,
  "violating_fields": ["price"]
}
```

Dry-run response:

```json
{
  "dry_run": true,
  "before": { "price": 100, "sale_price": null, "sale_type": 0, "start_date": null, "end_date": null },
  "after": { "price": 120, "sale_price": 99, "sale_type": 1, "start_date": "2026-11-21T00:00:00+00:00", "end_date": "2026-11-30T23:59:59+00:00" }
}
```

Live response (`200`): `{ "dry_run": false, "data": { ...product shape... } }`.

`$product->save()` triggers the model observer, which calls `EcommerceHelper::clearProductMaxPriceCache()`;
the controller does not duplicate that call.

## 5. Registry-driven resources

`src/Registry/ResourceRegistry.php` declares every generic resource. Each entry names its Eloquent model,
Botble permission flags, searchable columns, filterable columns with allowed values, writable fields with
Laravel validation rules, redacted fields, `read_only` and `uses_slug`. Entries are guarded at runtime: a
resource whose model class is missing or whose plugin is not active reports `available: false` and returns
`404 resource_unavailable`.

### `GET /resources`

Ability: `mcp:read`. Optional query: `group` (`cms`, `urls`, `locations`, `b2b`, `ecommerce`, `audit`),
`resource[]` (one or more resource keys) and `detail` (`summary` | `full`).

The default response is the **summary**: the full registry with validation rules for 35 resources is several
hundred KB, which is useless as a discovery call.

```json
{
  "data": [
    {
      "key": "pages",
      "group": "cms",
      "label": "Pages",
      "available": true,
      "read_only": false,
      "uses_slug": true,
      "permissions": { "list": "pages.index", "create": "pages.create", "edit": "pages.edit", "delete": "pages.destroy" }
    }
  ],
  "meta": { "total": 35, "groups": ["cms", "urls", "locations", "b2b", "ecommerce", "audit"] }
}
```

`detail=full` (or asking for specific resources with `resource[]=pages`, which implies `full`) adds the write
contract for the resources returned:

```json
{
  "key": "pages",
  "searchable_columns": ["name", "description"],
  "filterable_columns": ["status", "template"],
  "filter_options": { "status": ["published", "draft", "pending"] },
  "writable_fields": { "name": ["required", "string", "max:255"], "status": ["required", "string", "in:published,draft,pending"] },
  "create_only_fields": {},
  "redacted_fields": [],
  "untrusted_fields": [],
  "sortable_columns": ["id", "name", "status", "created_at", "updated_at"],
  "allowed_statuses": ["published", "draft", "pending"]
}
```

`create_only_fields` are accepted on `POST` and never on `PATCH`. `auctions` uses it for `starting_price`, so a
starting price can be set once and is immutable afterwards.

### `GET /resources/{resource}`

Ability: `mcp:read` plus the resource's `list` Botble permission.

Query: `search`, `filter[<column>]=<value>`, `sort_by`, `sort_dir` (`asc|desc`), `per_page` (max 100),
`page`. `filter` also accepts a JSON object in a single `filter` parameter.

Unknown or non-filterable columns return `422 unknown_filter`; a value outside the allowed set returns
`422 invalid_filter_value`; an unsupported sort column returns `422 invalid_sort_column`.

Returns `{ data, links, meta }` like every other list endpoint.

### `GET /resources/{resource}/{id}`

Ability: `mcp:read` plus the `list` permission. Returns `{ "data": { ... } }`. Redacted fields are removed.

### `POST /resources/{resource}` and `PATCH /resources/{resource}/{id}`

Ability: `mcp:write` plus the resource's `create` / `edit` permission.

- `read_only` resources → `403 resource_read_only`.
- A resource without a create/edit permission → `403 resource_operation_unsupported`.
- `Idempotency-Key` is required → otherwise `422 idempotency_key_required`.
- `dry_run` defaults to `true`. Dry runs are never cached, so the same key can be reused for the live call.
- Only the resource's `writable_fields` are accepted; unknown keys are dropped. Validation failures return
  `422 validation_failed` with an `errors` object.
- Response: `{ dry_run, before, after, data }` (`before` is `null` on create, `data` equals `after` on a dry run).
- Live writes run in a transaction, fire Botble's `CreatedContentEvent` / `UpdatedContentEvent`, and create
  the slug row for slug-enabled models so storefront URLs resolve immediately.

### `DELETE /resources/{resource}/{id}`

Ability: `mcp:delete` plus the resource's `delete` permission.

- `read_only` resources → `403 resource_read_only`.
- `Idempotency-Key` required.
- `dry_run` defaults to `true`.
- `dry_run: false` without `confirm_delete: true` → `422 delete_confirmation_required`.
- Live deletes fire `DeletedContentEvent`, remove the slug row, and log the full `before_state`.

### Registry table

| Key | Group | Model | Permissions (list/create/edit/delete) | Read-only | Slug |
| --- | --- | --- | --- | --- | --- |
| `pages` | cms | `Botble\Page\Models\Page` | `pages.index` / `pages.create` / `pages.edit` / `pages.destroy` | no | morph |
| `blog_posts` | cms | `Botble\Blog\Models\Post` | `posts.index` / `posts.create` / `posts.edit` / `posts.destroy` | no | morph |
| `blog_categories` | cms | `Botble\Blog\Models\Category` | `categories.index` / `.create` / `.edit` / `.destroy` | no | morph |
| `blog_tags` | cms | `Botble\Blog\Models\Tag` | `tags.index` / `.create` / `.edit` / `.destroy` | no | morph |
| `faqs` | cms | `Botble\Faq\Models\Faq` | `faq.index` / `.create` / `.edit` / `.destroy` | no | — |
| `faq_categories` | cms | `Botble\Faq\Models\FaqCategory` | `faq_category.index` / `.create` / `.edit` / `.destroy` | no | — |
| `simple_sliders` | cms | `Botble\SimpleSlider\Models\SimpleSlider` | `simple-slider.index` / `.create` / `.edit` / `.destroy` | no | — |
| `simple_slider_items` | cms | `Botble\SimpleSlider\Models\SimpleSliderItem` | `simple-slider-item.index` / `.create` / `.edit` / `.destroy` | no | — |
| `ads` | cms | `Botble\Ads\Models\Ads` | `ads.index` / `.create` / `.edit` / `.destroy` | no | — |
| `contacts` | cms | `Botble\Contact\Models\Contact` | `contacts.index` / — / `contacts.edit` / `contacts.destroy` | no | — |
| `contact_replies` | cms | `Botble\Contact\Models\ContactReply` | `contacts.index` / `contacts.edit` / `contacts.edit` / `contacts.destroy` | no | — |
| `newsletters` | cms | `Botble\Newsletter\Models\Newsletter` | `newsletter.index` / — / — / `newsletter.destroy` | no | — |
| `url_redirects` | urls | `ArchiElite\UrlRedirector\Models\UrlRedirector` | `url-redirector.index` / `.create` / `.edit` / `.destroy` | no | — |
| `short_urls` | urls | `ArchiElite\UrlShortener\Models\UrlShortener` | `url_shortener.index` / `.create` / `.edit` / `.destroy` | no | — |
| `countries` | locations | `Botble\Location\Models\Country` | `country.index` / `.create` / `.edit` / `.destroy` | no | — |
| `states` | locations | `Botble\Location\Models\State` | `state.index` / `.create` / `.edit` / `.destroy` | no | column |
| `cities` | locations | `Botble\Location\Models\City` | `city.index` / `.create` / `.edit` / `.destroy` | no | column |
| `auctions` | b2b | `Vendora\Auction\Models\Auction` | `auction.index` / `.create` / `.edit` / `.destroy` | no | column |
| `auction_bids` | b2b | `Vendora\Auction\Models\AuctionBid` | `auction.index` / — / — / — | yes | — |
| `rfqs` | b2b | `Botble\Rfq\Models\Rfq` | `rfq.index` / `.create` / `.edit` / `.destroy` | no | — |
| `rfq_quotes` | b2b | `Botble\Rfq\Models\RfqQuote` | `rfq.quotes.index` / — / — / — | yes | — |
| `fob_request_quotes` | b2b | `FriendsOfBotble\RequestQuote\Models\RequestQuote` | `request-quote.index` / — / `request-quote.index` / `request-quote.destroy` | no | — |
| `product_categories` | ecommerce | `Botble\Ecommerce\Models\ProductCategory` | `product-categories.index` / `.create` / `.edit` / `.destroy` | no | morph |
| `product_brands` | ecommerce | `Botble\Ecommerce\Models\Brand` | `brands.index` / `.create` / `.edit` / `.destroy` | no | morph |
| `product_tags` | ecommerce | `Botble\Ecommerce\Models\ProductTag` | `product-tag.index` / `.create` / `.edit` / `.destroy` | no | — |
| `product_collections` | ecommerce | `Botble\Ecommerce\Models\ProductCollection` | `product-collections.index` / `.create` / `.edit` / `.destroy` | no | column |
| `product_labels` | ecommerce | `Botble\Ecommerce\Models\ProductLabel` | `product-label.index` / `.create` / `.edit` / `.destroy` | no | — |
| `product_reviews` | ecommerce | `Botble\Ecommerce\Models\Review` | `reviews.index` / `reviews.create` / `reviews.publish` / `reviews.destroy` | no | — |
| `discounts` | ecommerce | `Botble\Ecommerce\Models\Discount` | `discounts.index` / `.create` / `.edit` / `.destroy` | no | — |
| `spec_groups` | ecommerce | `Botble\Ecommerce\Models\SpecificationGroup` | `ecommerce.specification-groups.index` / `.create` / `.edit` / `.destroy` | no | — |
| `spec_attributes` | ecommerce | `Botble\Ecommerce\Models\SpecificationAttribute` | `ecommerce.specification-attributes.index` / `.create` / `.edit` / `.destroy` | no | — |
| `spec_tables` | ecommerce | `Botble\Ecommerce\Models\SpecificationTable` | `ecommerce.specification-tables.index` / `.create` / `.edit` / `.destroy` | no | — |
| `payments` | audit | `Botble\Payment\Models\Payment` | `payment.index` / — / — / — | yes | — |
| `activity_logs` | audit | `Botble\AuditLog\Models\AuditHistory` | `audit-log.index` / — / — / `audit-log.destroy` | yes | — |
| `mcp_audit_logs` | audit | `Botble\McpAdminApi\Models\McpAuditLog` | — (ability only) | yes | — |

### Money and award safety

`auctions` exposes content and scheduling fields but never `starting_price`, `current_bid`, `winner_id`,
`winning_bid` or `bid_count`. `rfqs` never exposes `awarded_quote_id`. `auction_bids` and `rfq_quotes` are
read-only. Award/winner logic stays inside the auction and RFQ plugins.

### Redacted fields

`payments` redacts `metadata` and `charge_id` (gateway payloads can carry provider secrets). `activity_logs`
redacts `ip_address`, `user_agent` and `request`. `product_reviews` redacts `customer_email`.
`mcp_audit_logs` redacts `ip_address`.

## 6. Ecommerce, marketplace and media writes

All of these share the §4 rules: `Idempotency-Key` required, `dry_run` defaulting to `true`, the shared
`{ dry_run, before, after, data }` envelope, a Botble permission check per operation, and an audit row for
every call including dry runs and rejections.

### `POST /products`, `PATCH /products/{id}`, `DELETE /products/{id}`

Permissions: `products.create` / `products.edit` / `products.destroy`.

Writable fields: `name`, `sku`, `description`, `content`, `status`, `price`, `sale_price`, `sale_type`,
`start_date`, `end_date`, `quantity`, `stock_status`, `with_storehouse_management`,
`allow_checkout_when_out_of_stock`, `weight`, `length`, `wide`, `height`, `image`, `images`, `is_featured`,
`brand_id`, `store_id`, `product_type`, `specification_table_id`, `barcode`, `tax_id`, `categories`, `tags`,
`product_collections`, `product_labels`, `attribute_sets`, `slug`.

- `cost_per_item` is not writable and never returned.
- Relations are only synced when the key is present, so a partial patch never clears a relation.
- `tags` accepts ids or names; a new name creates the product tag plus its slug.
- When the product already has variations, `price`, `sale_price`, `sale_type`, `sku`, `quantity`,
  `stock_status`, `with_storehouse_management`, `allow_checkout_when_out_of_stock`, `start_date`, `end_date`,
  `length`, `wide`, `height` and `weight` are **ignored** (they belong to the variation rows) and listed in
  `ignored_fields` in the response.
- The >50% price-drop guardrail of §4 applies to `price` and `sale_price` here too.
- Live deletes require `confirm_delete: true`; product deletion cascades exactly as the admin panel does
  (variations, taxonomies, reviews, files, slug).

### Product variations

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `POST /products/{id}/variations` | `products.edit` | `attribute_ids` required (min 1, existing attribute ids) |
| `PATCH /products/{id}/variations/{variationId}` | `products.edit` | all fields optional; `attribute_ids` re-writes the items |
| `DELETE /products/{id}/variations/{variationId}` | `products.destroy` | needs `confirm_delete: true` live |

Fields: `attribute_ids`, `sku`, `price`, `sale_price`, `sale_type`, `quantity`, `stock_status`,
`with_storehouse_management`, `allow_checkout_when_out_of_stock`, `image`, `images`, `is_default`,
`description`.

A variation is stored the Botble way: a row in `ec_product_variations`, its attribute rows in
`ec_product_variation_items`, and a child product in `ec_products` with `is_variation = 1`. The parent's
attribute sets are attached from the given attributes. The first variation of a product becomes the default
one, and deleting the default promotes the next variation. Creating a variation with exactly the same
attribute set as an existing one returns `409 variation_exists` with its `variation_id`.

### `PATCH /orders/{id}`

Permission: `orders.edit`. Fields: `status` (`pending`, `processing`, `completed`, `canceled`,
`partial_returned`, `returned`), `is_confirmed`, `private_notes`, `cancellation_reason`,
`cancellation_reason_description`, `confirm_cancel`.

- `status: canceled` is P0. Without `confirm_cancel: true` the API answers `422 cancel_confirmation_required`
  and changes nothing. With it, Botble's `OrderHelper::cancelOrder()` runs: the status becomes `canceled`,
  `is_confirmed` is set, a pending payment is canceled, stock is restored for products with storehouse
  management, `OrderCancelledEvent` fires, and the cancellation reason is stored.
- Cancelling an order that is already canceled returns `409 order_already_canceled` so stock is never restored
  twice.
- `status: completed` runs `OrderHelper::setOrderCompleted()` (sets `completed_at`, fires the event, writes the
  history row). `is_confirmed: true` runs `OrderHelper::confirmOrder()`. Any other status change is written
  directly and recorded in `ec_order_histories` as `update_status`.
- A call with none of these fields returns `422 nothing_to_update`.

### `PATCH /orders/{id}/shipment`

Permission: `ecommerce.shipments.edit`. Fields: `status` (`pending`, `approved`,
`ready_to_be_shipped_out`, `picking`, `picked`, `delivering`, `delivered`, `canceled`), `tracking_id`,
`shipping_company_name`, `tracking_link`, `note`, `date_shipped`, `estimate_date_shipped`.

Creates the shipment when the order has none, and always appends an `ec_shipment_histories` row. Moving to
`delivered` fills `date_shipped` when it is empty; completing the order itself stays an explicit
`PATCH /orders/{id}` with `status: completed`.

### `POST /stores`, `PATCH /stores/{id}` (marketplace only)

Permissions: `marketplace.store.create` / `marketplace.store.edit`.

Fields: `name`, `email`, `phone`, `address`, `country`, `state`, `city`, `zip_code`, `company`, `customer_id`,
`logo`, `logo_square`, `cover_image`, `description`, `content`, `status` (`published`, `pending`, `blocked`),
`slug`. Status changes keep Botble's own hook, which republishes or blocks the store's products.

### `PATCH /withdrawals/{id}` (marketplace only)

Permission: `marketplace.withdrawal.edit`. Fields: `status`, `transaction_id`, `description`,
`confirm_financial_action`.

- `completed`, `canceled` and `refused` move money: without `confirm_financial_action: true` the API answers
  `422 financial_confirmation_required` and changes nothing.
- Transitions follow Botble's own table (`pending` → `processing|canceled|refused`,
  `processing` → `completed|canceled|refused`); anything else is `422 invalid_status_transition`, and a
  withdrawal in a terminal state is `409 withdrawal_status_locked`.
- Money is never re-implemented here: the `Withdrawal` model's own hook restores the vendor balance when a
  pending/processing withdrawal is canceled or refused.
- `bank_info` and proof `images` are never returned.

### Media

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /media` | `files.index` | `folder_id?`, `search?`, `per_page?` (max 100), `page?`; returns `{ data, folders, meta }` |
| `POST /media/folders` | `folders.create` | `name`, `parent_id?`; creates the folder through `RvMedia` |
| `POST /media/upload` | `files.create` | multipart `file` **or** remote `url`, plus `folder_id?` |
| `DELETE /media/{type}/{id}` | `files.destroy` / `folders.destroy` | `type` is `files` or `folders`; soft delete, needs `confirm_delete: true` live |

`POST /media/upload` accepts either an uploaded file or a remote url. A remote url is fetched **only** when:

- the scheme is `http` or `https`;
- the url carries no credentials and the host is not `localhost`;
- every resolved address (A and AAAA) is public — loopback, private, link-local, unique-local and reserved
  ranges are rejected with `422 url_not_allowed`;
- the response is not a redirect (`422 remote_redirect_not_allowed`);
- the body is at most `media.max_remote_mb` (10 MB, `422 remote_file_too_large`) and the detected mime type is
  in `media.allowed_remote_mime_types` (`422 remote_file_type_rejected`).

The connection is pinned to the validated address, so a second DNS answer cannot redirect the fetch. Accepted
files go through Botble's own `RvMedia::handleUpload()`, so naming, paths, thumbnails and the configured cloud
driver behave exactly like the admin panel.

## 7. Platform Admin endpoints (`/system/*`)

Every route below requires `mcp:system` plus the method ability (see §1). The Botble permission in each table is
checked on top of that, so a system token whose admin account lost the flag still gets `403 missing_admin_permission`.

Result envelope: reads return their payload directly; writes return `{ dry_run, before, after, data, … }` and,
for a live write, `written` / `skipped_masked_secrets` where they apply. A write also requires an
`Idempotency-Key`. A **live** system write needs `dry_run: false` **and** `confirm_system_change: true`;
deletes need `confirm_delete: true` instead of the confirmation flag.

### Secret masking (settings and theme options)

Any key containing `secret`, `password`, `pass`, `token`, `api_key`, `apikey`, `private_key`, `client_secret`,
`webhook`, `signature`, `store_password`, `auth_key`, `access_key` or `encryption_key` (case-insensitive) is a
secret:

- reads return `"value": "********"` when a value exists and `null` when it does not, plus `is_secret` and `is_set`;
- audit rows store `"[REDACTED]"` instead of the value;
- sending `"********"` back in a write is a no-op and is listed in `skipped_masked_secrets`, so a partial update
  can never blank a real credential.

### Settings

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/settings` | `settings.index` | `group?` (default `general`; `all` and the configured module groups are accepted), `prefix?`, `search?`, `per_page?` (max 200), `page?` |
| `PATCH /system/settings` | per group (`settings.options`, `settings.email`, `settings.media`, `settings.admin-appearance`, `settings.cache`, `settings.others`) | `settings` (non-empty key => value object), `dry_run`, `confirm_system_change` |

`activated_plugins`, `theme`, `licensed_to` and `media_random_hash` are rejected with `409 protected_setting`:
plugin state has its own endpoint and the active theme must not change through a settings key. An unknown group
is `422 unknown_group`; a key in a group the admin account cannot edit is `403 missing_admin_permission` with a
`blocked` list.

### Appearance

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/appearance/theme-options` | `theme.options` | `locale?`; returns `theme`, `prefix`, `options` (masked) |
| `PATCH /system/appearance/theme-options` | `theme.options` | `options`, `locale?`, `dry_run`, `confirm_system_change` |
| `GET /system/appearance/custom-code` | `theme.options` | `custom_css`, `custom_header_js`, `custom_body_js`, `custom_footer_js`, `custom_html` |
| `PATCH /system/appearance/custom-code` | `theme.custom-css`, `theme.custom-js`, `theme.custom-html` per key | `code`, `dry_run`, `confirm_system_change`; aliases `css`, `header_js`, `body_js`, `footer_js`, `html` are accepted (`422 unknown_code_key` otherwise) |
| `GET /system/appearance/menus` | `menus.index` | `include_items?` (default true); also returns the theme's `locations` |
| `GET /system/appearance/menus/{id}` | `menus.index` | full node tree |
| `POST /system/appearance/menus` | `menus.create` | `name`, `slug?`, `status`, `locations?`, `items?` |
| `PATCH /system/appearance/menus/{id}` | `menus.edit` | same fields; `items` replaces the whole tree, nodes with a known `id` are updated in place |
| `DELETE /system/appearance/menus/{id}` | `menus.destroy` | `confirm_delete` |
| `GET /system/appearance/widgets` | `widgets.index` | grouped by `sidebar_id` for the active theme |
| `POST /system/appearance/widgets` | `widgets.index` | `sidebar_id`, `widget_id`, `data?` |
| `PATCH /system/appearance/widgets/reorder` | `widgets.index` | `order` (widget ids in the new order) |
| `PATCH /system/appearance/widgets/{id}` | `widgets.index` | `data?`, `position?`, `sidebar_id?` |
| `DELETE /system/appearance/widgets/{id}` | `widgets.index` | `confirm_delete` |

A menu status must be `published`, `draft` or `pending` (`422 invalid_status`). Menu nodes are written through the
`MenuNode` model, so Botble's casts apply, and the menu cache is flushed after each write.

### Plugins

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/plugins` | `plugins.index` | `alias`, `name`, `version`, `provider`, `active`, `requires`, plus `duplicate_providers` and `protected_aliases` |
| `POST /system/plugins/{alias}/activate` | `plugins.edit` | `dry_run`, `confirm_system_change` |
| `POST /system/plugins/{alias}/deactivate` | `plugins.edit` | same; `mcp-admin-api` itself is always refused |

Deactivating `mcp-admin-api` returns `403 self_lockout_blocked`, because the API and its token management would
disappear with no remote way back. An already-active/inactive plugin is `409 plugin_already_active` /
`plugin_already_inactive`; an unknown alias is `404 plugin_not_found`.

### Maintenance mode

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/maintenance` | `core.system` | `is_down`, `secret`, `bypass_path`, `excluded_paths`, `mcp_reachable` |
| `POST /system/maintenance/enable` | `core.system` | `dry_run`, `confirm_system_change` |
| `POST /system/maintenance/disable` | `core.system` | `dry_run` |

The mode is written with Botble's own support class / Laravel's file driver, and two anti-lockout rules hold:

1. the down file always carries a `secret` path, so a human browser can bypass the 503 even if the token is lost;
2. `/api/v1/admin-mcp` and `/api/v1/admin-mcp/*` are added to `PreventRequestsDuringMaintenance::except()`, so this
   API stays reachable and `POST /system/maintenance/disable` can always switch the site back on.

The secret is returned in the response but never written to an audit row. Enabling twice answers `changed: false`.

### System info, cache and backups

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/info` | `core.system` | versions, environment, drivers, disk usage, plugin counts — never `.env` values, credentials or paths |
| `POST /system/cache/clear` | `settings.cache` | `types` (`all`, `application`, `config`, `route`, `view`, `cms`), `dry_run`, `confirm_system_change` |
| `GET /system/backups` | `backups.index` | `backup_unavailable` (404) when the backup plugin is inactive |
| `POST /system/backups` | `backups.index` | `name?`, `description?`, `backup_only_database?`, `dry_run`, `confirm_system_change`; MySQL only (`422 backup_driver_unsupported`) |
| `DELETE /system/backups/{key}` | `backups.index` | key format `Y-m-d-H-i-s`, `confirm_delete` |

### Languages

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/languages` | `languages.index` | `404 language_unavailable` when the language plugin is inactive |
| `POST /system/languages` | `languages.index` | `lang_name`, `lang_locale`, `lang_code`, `lang_is_default?`, `lang_is_rtl?`, `lang_flag?`, `lang_order?` |
| `PATCH /system/languages/{id}` | `languages.index` | same fields |
| `DELETE /system/languages/{id}` | `languages.index` | `confirm_delete`; the default language is `409 default_language_protected` |

### Admin users, roles, permissions and tokens

| Endpoint | Permission | Notes |
| --- | --- | --- |
| `GET /system/permissions` | `roles.index` | the real Botble permission flags, for role writes |
| `GET /system/users` | `users.index` | `search?`, `role_id?`, `per_page?` (max 200), `page?` |
| `GET /system/users/{id}` | `users.index` | one admin |
| `POST /system/users` | `users.create` | `email`, `password` (min 8), `username?`, `first_name?`, `last_name?`, `phone?`, `super_user?`, `roles?` |
| `PATCH /system/users/{id}` | `users.edit` | any of the above; a `super_user` change needs `confirm_system_change` |
| `DELETE /system/users/{id}` | `users.destroy` | `confirm_delete` |
| `GET /system/roles` | `roles.index` | `include_available_permissions?` |
| `GET /system/roles/{id}` | `roles.index` | one role plus the permission catalogue |
| `POST /system/roles` | `roles.create` | `name`, `description?`, `permissions?`, `is_default?` |
| `PATCH /system/roles/{id}` | `roles.edit` | same fields |
| `DELETE /system/roles/{id}` | `roles.destroy` | `confirm_delete`; attached users are detached |
| `GET /system/tokens` | `users.edit` | `admin_user_id?`; the hash is never serialized |
| `POST /system/tokens` | `users.edit` | `user_id` or `email`, `name?`, `abilities`, `days?` (1–3650 or null), `allow_super_admin?`; plaintext returned once |
| `DELETE /system/tokens/{id}` | `users.edit` | `confirm_delete` |

Passwords and `remember_token` are never serialized (`password: "[WRITE-ONLY]"` in the diff, absent from records).
A minted token's plaintext appears exactly once in `data.token` and as `"[NOT LOGGED]"` in the audit row.
Minting for a super admin needs `allow_super_admin: true` (`403 super_admin_token_forbidden`).

### Anti-self-brick rules

| Rule | Response |
| --- | --- |
| Deactivate `mcp-admin-api` | `403 self_lockout_blocked` |
| Delete or demote the last super admin | `409 last_super_admin_protected` |
| Delete the authenticated admin | `409 self_user_protected` |
| Revoke the token used for the request | `409 self_token_protected` |
| Delete the default language | `409 default_language_protected` |

## 8. Deliberately not implemented

- Refunds and payment capture
- Order creation or deletion
- Bulk writes of any kind
- Any access to `cost_per_item`, `bank_info`, or withdrawal proof `images`
- Binary (multipart) uploads from the Node MCP client — the API accepts them, the JSON client only sends a url

## 9. Status codes

| Status | When |
| --- | --- |
| 200 | Successful read, dry run, or live write |
| 401 | Unauthenticated / expired token |
| 403 | Non-admin principal, missing ability, missing permission |
| 403 | `resource_read_only`, `resource_operation_unsupported` on generic writes |
| 404 | Unknown product/order/resource (`unknown_resource`, `resource_unavailable`, `resource_not_found`) |
| 404 | `product_not_found`, `variation_not_found`, `order_not_found`, `store_not_found`, `withdrawal_not_found`, `media_not_found`, `invalid_media_type` |
| 409 | `variation_exists`, `order_already_canceled`, `withdrawal_status_locked` |
| 409 | `protected_setting`, `plugin_already_active`, `plugin_already_inactive`, `last_super_admin_protected`, `self_user_protected`, `self_token_protected`, `default_language_protected` |
| 403 | `missing_system_ability`, `self_lockout_blocked`, `super_admin_token_forbidden` |
| 404 | `plugin_not_found`, `backup_unavailable`, `language_unavailable` |
| 422 | Validation failure, missing `Idempotency-Key`, pricing rule violation, `delete_confirmation_required`, `unknown_filter`, `invalid_filter_value`, `invalid_sort_column`, `nothing_to_update`, `cancel_confirmation_required`, `financial_confirmation_required`, `invalid_status_transition`, `url_not_allowed`, `url_unresolvable`, `remote_redirect_not_allowed`, `remote_file_too_large`, `remote_file_type_rejected`, `file_too_large`, `media_upload_rejected`, `system_confirmation_required`, `unknown_group`, `settings_required`, `options_required`, `code_required`, `unknown_code_key`, `invalid_status`, `types_required`, `invalid_cache_type`, `plugin_activation_failed`, `backend_driver_unsupported` |
| 429 | Named rate limiter exceeded |
