<?php

namespace Botble\McpAdminApi\Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesApiSchema
{
    protected function createApiSchema(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->longText('value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('username')->nullable();
                $table->string('email')->unique();
                $table->string('password');
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('phone', 20)->nullable();
                $table->unsignedBigInteger('avatar_id')->nullable();
                $table->boolean('super_user')->default(false);
                $table->text('permissions')->nullable();
                $table->timestamp('last_login')->nullable();
                $table->timestamp('email_verified_at')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table): void {
                $table->id();
                $table->morphs('tokenable');
                $table->string('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('admin_notifications')) {
            Schema::create('admin_notifications', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->string('description', 400)->nullable();
                $table->string('action_label')->nullable();
                $table->string('action_url')->nullable();
                $table->string('permission')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_customers')) {
            Schema::create('ec_customers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('avatar')->nullable();
                $table->string('status', 60)->default('activated');
                $table->boolean('is_vendor')->default(false);
                $table->decimal('balance', 15, 2)->default(0);
                $table->decimal('total_fee', 15, 2)->default(0);
                $table->decimal('total_revenue', 15, 2)->default(0);
                $table->dateTime('vendor_verified_at')->nullable();
                // VendorBlockedController stores the reason a vendor was blocked.
                $table->string('block_reason', 400)->nullable();
                $table->text('private_notes')->nullable();
                $table->date('dob')->nullable();
                $table->dateTime('confirmed_at')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        // Customer::deleted() detaches discounts and used coupons, drops the
        // wishlist and the stored carts before the row goes. Those tables are not
        // modelled anywhere else in this suite, so they are created bare.
        foreach ([
            'ec_discount_customers' => ['customer_id', 'discount_id'],
            'ec_customer_used_coupons' => ['customer_id', 'discount_id'],
            'ec_wish_lists' => ['customer_id', 'product_id'],
            'ec_cart' => ['customer_id', 'instance'],
        ] as $tableName => $columns) {
            if (Schema::hasTable($tableName)) {
                continue;
            }

            Schema::create($tableName, function (Blueprint $table) use ($columns): void {
                $table->id();

                foreach ($columns as $column) {
                    $table->unsignedBigInteger($column)->nullable();
                }

                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_tax_information')) {
            Schema::create('ec_order_tax_information', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->string('company_name')->nullable();
                $table->string('company_address')->nullable();
                $table->string('company_tax_code')->nullable();
                $table->string('company_email')->nullable();
                $table->timestamps();
            });
        }

        // Tax breakdown rows that InvoiceHelper::store() walks and copies from the
        // order line to the invoice line.
        foreach ([
            'ec_order_product_tax_components' => 'order_product_id',
            'ec_invoice_item_tax_components' => 'invoice_item_id',
        ] as $taxTable => $ownerColumn) {
            if (Schema::hasTable($taxTable)) {
                continue;
            }

            Schema::create($taxTable, function (Blueprint $table) use ($ownerColumn): void {
                $table->id();
                $table->unsignedBigInteger($ownerColumn);
                $table->string('name', 191);
                $table->string('code', 50);
                $table->decimal('rate', 8, 4)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('jurisdiction', 191)->nullable();
                $table->text('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_shipping')) {
            Schema::create('ec_shipping', function (Blueprint $table): void {
                $table->id();
                $table->string('title')->nullable();
                $table->string('country', 120)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_shipping_rules')) {
            Schema::create('ec_shipping_rules', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('type', 60)->default('based_on_price');
                $table->decimal('from', 15, 2)->default(0);
                $table->decimal('to', 15, 2)->nullable();
                $table->decimal('price', 15, 2)->default(0);
                $table->unsignedBigInteger('shipping_id');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_shipping_rule_items')) {
            Schema::create('ec_shipping_rule_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('shipping_rule_id');
                $table->string('name', 120)->nullable();
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('zip_code', 20)->nullable();
                $table->string('zip_code_from', 20)->nullable();
                $table->string('zip_code_to', 20)->nullable();
                $table->decimal('adjustment_price', 15, 2)->default(0);
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_flash_sales')) {
            Schema::create('ec_flash_sales', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->date('end_date');
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_flash_sale_products')) {
            Schema::create('ec_flash_sale_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('flash_sale_id');
                $table->unsignedBigInteger('product_id');
                $table->decimal('price', 15, 2)->default(0);
                $table->unsignedInteger('quantity')->default(0);
                $table->unsignedInteger('sold')->default(0);
                $table->primary(['flash_sale_id', 'product_id']);
            });
        }

        if (! Schema::hasTable('ec_taxes')) {
            Schema::create('ec_taxes', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->decimal('percentage', 8, 4)->default(0);
                $table->unsignedInteger('priority')->default(0);
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_tax_rules')) {
            Schema::create('ec_tax_rules', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tax_id');
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('zip_code', 20)->nullable();
                $table->decimal('percentage', 8, 4)->default(0);
                $table->unsignedInteger('priority')->default(0);
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_invoices')) {
            Schema::create('ec_invoices', function (Blueprint $table): void {
                $table->id();
                $table->string('reference_type');
                $table->unsignedBigInteger('reference_id');
                $table->string('code')->unique();
                $table->string('customer_name')->nullable();
                $table->string('company_name')->nullable();
                $table->string('company_logo')->nullable();
                $table->string('customer_email')->nullable();
                $table->string('customer_phone')->nullable();
                $table->string('customer_address')->nullable();
                $table->string('customer_tax_id')->nullable();
                $table->decimal('sub_total', 15)->default(0);
                $table->decimal('tax_amount', 15)->default(0);
                $table->decimal('shipping_amount', 15)->default(0);
                $table->decimal('shipping_tax_amount', 15)->default(0);
                $table->decimal('discount_amount', 15)->default(0);
                $table->decimal('payment_fee', 15)->default(0);
                $table->string('shipping_option', 60)->nullable();
                $table->string('shipping_method', 60)->default('default');
                $table->string('coupon_code', 120)->nullable();
                $table->string('discount_description')->nullable();
                $table->decimal('amount', 15)->default(0);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->string('status')->default('pending');
                $table->timestamp('paid_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_invoice_items')) {
            Schema::create('ec_invoice_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('invoice_id');
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('name');
                $table->string('description', 400)->nullable();
                $table->string('image')->nullable();
                $table->integer('qty');
                $table->decimal('price', 15)->default(0);
                $table->decimal('sub_total', 15)->default(0);
                $table->decimal('tax_amount', 15)->default(0);
                $table->decimal('discount_amount', 15)->default(0);
                $table->decimal('amount', 15)->default(0);
                $table->text('options')->nullable();
                $table->text('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_customer_addresses')) {
            Schema::create('ec_customer_addresses', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email', 60)->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('address');
                $table->string('zip_code', 20)->nullable();
                $table->foreignId('customer_id');
                $table->tinyInteger('is_default')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_products')) {
            Schema::create('ec_products', function (Blueprint $table): void {
                $table->id();
                // Subscription expiry stamps this so a renewal can republish; the
                // marketplace visibility service refuses to run without it.
                $table->dateTime('unpublished_by_subscription_at')->nullable();
                $table->string('name')->default('');
                $table->text('description')->nullable();
                $table->longText('content')->nullable();
                $table->string('image')->nullable();
                $table->text('images')->nullable();
                $table->text('video_media')->nullable();
                $table->string('sku')->nullable();
                $table->integer('order')->default(0);
                $table->integer('quantity')->default(0);
                $table->boolean('allow_checkout_when_out_of_stock')->default(false);
                $table->boolean('with_storehouse_management')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->unsignedBigInteger('brand_id')->nullable();
                $table->boolean('is_variation')->default(false);
                $table->unsignedInteger('variations_count')->default(0);
                $table->tinyInteger('sale_type')->default(0);
                $table->decimal('price', 15, 2)->default(0);
                $table->decimal('sale_price', 15, 2)->nullable();
                $table->timestamp('start_date')->nullable();
                $table->timestamp('end_date')->nullable();
                $table->float('length')->nullable();
                $table->float('wide')->nullable();
                $table->float('height')->nullable();
                $table->float('weight')->nullable();
                $table->unsignedBigInteger('tax_id')->nullable();
                $table->integer('views')->default(0);
                $table->string('stock_status', 60)->default('in_stock');
                $table->string('barcode')->nullable();
                $table->decimal('cost_per_item', 15, 2)->nullable();
                $table->boolean('price_includes_tax')->default(false);
                $table->integer('minimum_order_quantity')->nullable();
                $table->integer('maximum_order_quantity')->nullable();
                $table->boolean('generate_license_code')->default(false);
                $table->string('license_code_type', 60)->nullable();
                $table->boolean('notify_attachment_updated')->default(false);
                $table->unsignedBigInteger('specification_table_id')->nullable();
                $table->string('status', 60)->default('published');
                $table->string('product_type', 60)->nullable();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->string('created_by_type')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_variations')) {
            Schema::create('ec_product_variations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('configurable_product_id');
                $table->boolean('is_default')->default(false);
            });
        }

        // Product::relatedProducts() reads this pivot whenever a product is saved.
        if (! Schema::hasTable('ec_product_related_relations')) {
            Schema::create('ec_product_related_relations', function (Blueprint $table): void {
                $table->unsignedBigInteger('from_product_id')->index();
                $table->unsignedBigInteger('to_product_id')->index();
            });
        }

        if (! Schema::hasTable('ec_product_attributes')) {
            Schema::create('ec_product_attributes', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->string('slug')->nullable();
                $table->string('color')->nullable();
                $table->integer('order')->default(0);
                $table->unsignedBigInteger('attribute_set_id')->nullable();
                $table->string('image')->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_variation_items')) {
            Schema::create('ec_product_variation_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('variation_id');
                $table->unsignedBigInteger('attribute_id');
            });
        }

        // The ecommerce taxonomy tables that Product::delete() detaches from.
        if (! Schema::hasTable('ec_product_categories')) {
            Schema::create('ec_product_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('status', 60)->default('published');
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_category_product')) {
            Schema::create('ec_product_category_product', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('category_id');
            });
        }

        if (! Schema::hasTable('ec_product_collections')) {
            Schema::create('ec_product_collections', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_collection_products')) {
            Schema::create('ec_product_collection_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('product_collection_id');
            });
        }

        if (! Schema::hasTable('ec_product_labels')) {
            Schema::create('ec_product_labels', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('status', 60)->default('published');
                $table->string('color', 60)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_label_products')) {
            Schema::create('ec_product_label_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('product_label_id');
            });
        }

        if (! Schema::hasTable('ec_product_tags')) {
            Schema::create('ec_product_tags', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_tag_product')) {
            Schema::create('ec_product_tag_product', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('tag_id');
            });
        }

        if (! Schema::hasTable('ec_discount_products')) {
            Schema::create('ec_discount_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('discount_id');
            });
        }

        if (! Schema::hasTable('ec_product_cross_sale_relations')) {
            Schema::create('ec_product_cross_sale_relations', function (Blueprint $table): void {
                $table->unsignedBigInteger('from_product_id');
                $table->unsignedBigInteger('to_product_id');
            });
        }

        if (! Schema::hasTable('ec_product_up_sale_relations')) {
            Schema::create('ec_product_up_sale_relations', function (Blueprint $table): void {
                $table->unsignedBigInteger('from_product_id');
                $table->unsignedBigInteger('to_product_id');
            });
        }

        if (! Schema::hasTable('ec_grouped_products')) {
            Schema::create('ec_grouped_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('parent_product_id');
                $table->unsignedBigInteger('product_id');
            });
        }

        if (! Schema::hasTable('ec_tax_products')) {
            Schema::create('ec_tax_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('tax_id');
            });
        }

        if (! Schema::hasTable('ec_product_specification_attribute')) {
            Schema::create('ec_product_specification_attribute', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('attribute_id');
                $table->string('value')->nullable();
                $table->boolean('hidden')->default(false);
                $table->integer('order')->default(0);
            });
        }

        if (! Schema::hasTable('ec_flash_sale_products')) {
            Schema::create('ec_flash_sale_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('flash_sale_id');
                $table->decimal('price', 15, 2)->default(0);
                $table->integer('quantity')->default(0);
                $table->integer('sold')->default(0);
            });
        }

        if (! Schema::hasTable('ec_product_views')) {
            Schema::create('ec_product_views', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->date('date')->nullable();
                $table->integer('views')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_reviews')) {
            Schema::create('ec_reviews', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                // Customer::deleted() walks a customer's reviews and deletes each.
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_files')) {
            Schema::create('ec_product_files', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_license_codes')) {
            Schema::create('ec_product_license_codes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_currencies')) {
            Schema::create('ec_currencies', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->string('symbol', 10)->nullable();
                $table->boolean('is_prefix_symbol')->default(false);
                $table->unsignedTinyInteger('decimals')->default(2);
                $table->integer('order')->default(0);
                $table->double('exchange_rate')->default(1);
                $table->boolean('is_default')->default(false);
                $table->string('number_format_style')->nullable();
                $table->boolean('space_between_price_and_currency')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table): void {
                $table->id();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('refunded_amount', 15, 2)->default(0);
                $table->string('currency', 10)->nullable();
                $table->string('payment_channel', 60)->nullable();
                $table->string('payment_type', 60)->nullable();
                $table->string('charge_id')->nullable();
                $table->text('refund_note')->nullable();
                $table->text('metadata')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('status', 60)->default('pending');
                $table->unsignedBigInteger('order_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_orders')) {
            Schema::create('ec_orders', function (Blueprint $table): void {
                $table->id();
                $table->string('code')->nullable();
                $table->string('status', 60)->default('pending');
                $table->unsignedBigInteger('user_id')->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('shipping_amount', 15, 2)->default(0);
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->decimal('payment_fee', 15, 2)->default(0);
                $table->string('coupon_code')->nullable();
                $table->string('shipping_method', 60)->default('default');
                $table->string('shipping_option', 120)->nullable();
                $table->string('discount_description')->nullable();
                $table->string('token', 120)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_confirmed')->default(false);
                $table->boolean('is_finished')->default(false);
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_product')) {
            Schema::create('ec_order_product', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('product_name')->nullable();
                $table->integer('qty')->default(0);
                $table->decimal('price', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->integer('restock_quantity')->default(0)->nullable();
                $table->text('options')->nullable();
                $table->text('product_options')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_addresses')) {
            Schema::create('ec_order_addresses', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->string('type', 60)->default('shipping');
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('address')->nullable();
                $table->string('zip_code', 20)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_shipments')) {
            Schema::create('ec_shipments', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('status', 120)->default('pending');
                $table->string('tracking_id')->nullable();
                $table->string('shipping_company_name')->nullable();
                $table->string('tracking_link')->nullable();
                $table->text('note')->nullable();
                $table->timestamp('date_shipped')->nullable();
                $table->timestamp('estimate_date_shipped')->nullable();
                $table->timestamp('customer_delivered_confirmed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_histories')) {
            Schema::create('ec_order_histories', function (Blueprint $table): void {
                $table->id();
                $table->string('action', 120)->nullable();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->unsignedBigInteger('order_id');
                $table->text('extras')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_shipment_histories')) {
            Schema::create('ec_shipment_histories', function (Blueprint $table): void {
                $table->id();
                $table->string('action', 120)->nullable();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->unsignedBigInteger('shipment_id')->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->string('user_type')->nullable();
                $table->timestamps();
            });
        }

        // DuplicateProductService reads and writes the faq_schema_config meta box.
        if (! Schema::hasTable('meta_boxes')) {
            Schema::create('meta_boxes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('reference_id')->index();
                $table->string('reference_type')->nullable();
                $table->string('meta_key')->nullable();
                $table->text('meta_value')->nullable();
                $table->timestamps();
            });
        }

        // Pivots and tables DuplicateProductService copies when the panel duplicates
        // a product. Each one is queried unconditionally by the service.
        foreach ([
            'ec_product_category_product' => ['product_id', 'category_id'],
            'ec_product_with_attribute_set' => ['product_id', 'attribute_set_id'],
            'ec_product_cross_sale_relations' => ['from_product_id', 'to_product_id'],
            'ec_product_up_sale_relations' => ['from_product_id', 'to_product_id'],
            'ec_grouped_products' => ['parent_product_id', 'product_id'],
            'ec_tax_products' => ['product_id', 'tax_id'],
        ] as $duplicateTable => $duplicateColumns) {
            if (Schema::hasTable($duplicateTable)) {
                continue;
            }

            Schema::create($duplicateTable, function (Blueprint $table) use ($duplicateColumns): void {
                foreach ($duplicateColumns as $column) {
                    $table->unsignedBigInteger($column)->index();
                }
            });
        }

        if (! Schema::hasTable('ec_options')) {
            Schema::create('ec_options', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('name');
                $table->string('option_type', 60)->default('dropdown');
                $table->boolean('required')->default(false);
                $table->boolean('price_per_product')->default(false);
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_option_value')) {
            Schema::create('ec_option_value', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('option_id')->index();
                $table->string('option_value')->nullable();
                $table->decimal('affect_price', 15, 2)->default(0);
                $table->string('affect_type', 20)->default('fixed');
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_attribute_sets')) {
            Schema::create('ec_product_attribute_sets', function (Blueprint $table): void {
                $table->id();
                $table->string('title');
                $table->string('slug')->nullable();
                $table->string('display_layout')->nullable();
                $table->string('status', 60)->default('published');
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_with_attribute_set')) {
            Schema::create('ec_product_with_attribute_set', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('attribute_set_id');
            });
        }

        if (! Schema::hasTable('media_folders')) {
            Schema::create('media_folders', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug');
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('color', 60)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('media_files')) {
            Schema::create('media_files', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('mime_type', 120)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('url');
                $table->text('options')->nullable();
                $table->unsignedBigInteger('folder_id')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('alt')->nullable();
                $table->string('visibility', 20)->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('mp_stores')) {
            Schema::create('mp_stores', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('address')->nullable();
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('zip_code', 20)->nullable();
                $table->string('company')->nullable();
                $table->string('logo')->nullable();
                $table->string('logo_square')->nullable();
                $table->string('cover_image')->nullable();
                $table->text('description')->nullable();
                $table->longText('content')->nullable();
                $table->string('status', 60)->default('published');
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->boolean('is_verified')->default(false);
                $table->timestamp('verified_at')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->text('verification_note')->nullable();
                $table->string('certificate_file')->nullable();
                $table->string('government_id_file')->nullable();
                $table->timestamps();
            });
        }

        // Store::deleted() cascades to a store's discounts and detaches its orders,
        // so both tables have to exist for a store deletion to be testable.
        if (! Schema::hasTable('ec_discounts')) {
            Schema::create('ec_discounts', function (Blueprint $table): void {
                $table->id();
                $table->string('title')->nullable();
                $table->string('code', 20)->nullable();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->decimal('value', 15, 2)->default(0);
                $table->string('type', 60)->default('percentage');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_customer_revenues')) {
            Schema::create('mp_customer_revenues', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->decimal('sub_amount', 15, 2)->default(0)->nullable();
                $table->decimal('fee', 15, 2)->default(0)->nullable();
                $table->decimal('amount', 15, 2)->default(0)->nullable();
                $table->decimal('current_balance', 15, 2)->default(0)->nullable();
                $table->string('currency', 120)->nullable();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('type', 60)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_messages')) {
            Schema::create('mp_messages', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('name', 60);
                $table->string('email', 60);
                $table->longText('content');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_info')) {
            Schema::create('mp_vendor_info', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->decimal('balance', 15, 2)->default(0);
                $table->decimal('total_fee', 15, 2)->default(0);
                $table->decimal('total_revenue', 15, 2)->default(0);
                $table->text('bank_info')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_customer_withdrawals')) {
            Schema::create('mp_customer_withdrawals', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->decimal('fee', 15, 2)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('current_balance', 15, 2)->default(0);
                $table->string('currency', 120)->nullable();
                $table->text('description')->nullable();
                $table->string('payment_channel', 60)->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('status', 60)->default('pending');
                $table->text('images')->nullable();
                $table->text('bank_info')->nullable();
                $table->string('transaction_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pages')) {
            Schema::create('pages', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->longText('content')->nullable();
                $table->string('image')->nullable();
                $table->string('template', 120)->nullable();
                $table->string('description', 400)->nullable();
                $table->string('status', 60)->default('published');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('slugs')) {
            Schema::create('slugs', function (Blueprint $table): void {
                $table->id();
                $table->string('key');
                $table->unsignedBigInteger('reference_id');
                $table->string('reference_type');
                $table->string('prefix', 120)->nullable()->default('');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('revisions')) {
            Schema::create('revisions', function (Blueprint $table): void {
                $table->id();
                $table->string('revisionable_type');
                $table->unsignedBigInteger('revisionable_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('key', 120);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->timestamps();
            });
        }

        // Platform Admin (Phase 3) tables.
        if (! Schema::hasTable('activations')) {
            Schema::create('activations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('code', 120);
                $table->boolean('completed')->default(0);
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('user_meta')) {
            Schema::create('user_meta', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 120)->nullable();
                $table->string('value')->nullable();
                $table->unsignedBigInteger('user_id')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 120)->unique();
                $table->string('name', 120);
                $table->text('permissions')->nullable();
                $table->string('description', 400)->nullable();
                $table->tinyInteger('is_default')->unsigned()->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('role_users')) {
            Schema::create('role_users', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('role_id')->index();
                $table->nullableTimestamps();
            });
        }

        if (! Schema::hasTable('menus')) {
            Schema::create('menus', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 120)->unique()->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('menu_nodes')) {
            Schema::create('menu_nodes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('menu_id')->index();
                $table->unsignedBigInteger('parent_id')->default(0)->index();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('reference_type')->nullable();
                $table->string('url', 120)->nullable();
                $table->string('icon_font', 50)->nullable();
                $table->tinyInteger('position')->unsigned()->default(0);
                $table->string('title', 120)->nullable();
                $table->string('css_class', 120)->nullable();
                $table->string('target', 20)->default('_self');
                $table->tinyInteger('has_child')->unsigned()->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('menu_locations')) {
            Schema::create('menu_locations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('menu_id');
                $table->string('location', 120);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('widgets')) {
            Schema::create('widgets', function (Blueprint $table): void {
                $table->id();
                $table->string('widget_id', 120);
                $table->string('sidebar_id', 120);
                $table->string('theme', 120);
                $table->tinyInteger('position')->unsigned()->default(0);
                $table->text('data')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('languages')) {
            Schema::create('languages', function (Blueprint $table): void {
                $table->id('lang_id');
                $table->string('lang_name', 120);
                $table->string('lang_locale', 20);
                $table->string('lang_code', 20);
                $table->string('lang_flag', 20)->nullable();
                $table->tinyInteger('lang_is_default')->unsigned()->default(0);
                $table->integer('lang_order')->default(0);
                $table->tinyInteger('lang_is_rtl')->unsigned()->default(0);
            });
        }

        if (! Schema::hasTable('language_meta')) {
            Schema::create('language_meta', function (Blueprint $table): void {
                $table->id('lang_meta_id');
                $table->text('lang_meta_code')->nullable();
                $table->string('lang_meta_origin');
                $table->unsignedBigInteger('reference_id')->index();
                $table->string('reference_type', 120);
            });
        }

        if (! Schema::hasTable('mcp_admin_audit_logs')) {
            Schema::create('mcp_admin_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('admin_user_id')->nullable()->index();
                $table->string('mcp_client', 120)->nullable();
                $table->string('request_id', 64)->nullable()->index();
                $table->string('method', 10);
                $table->string('route', 255);
                $table->string('target_type', 60)->nullable();
                $table->string('target_id', 60)->nullable();
                $table->boolean('dry_run')->default(false);
                $table->string('idempotency_key', 120)->nullable();
                $table->json('before_state')->nullable();
                $table->json('after_state')->nullable();
                $table->unsignedSmallInteger('http_status');
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        // Marketplace subscriptions (Plan B1).
        if (! Schema::hasTable('mp_subscription_plans')) {
            Schema::create('mp_subscription_plans', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 191);
                $table->text('description')->nullable();
                $table->decimal('price', 15, 2)->default(0);
                $table->unsignedInteger('duration_value')->default(1);
                $table->string('duration_unit', 20)->default('month');
                $table->json('options')->nullable();
                $table->boolean('is_default')->default(false);
                $table->unsignedInteger('order')->default(0);
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscriptions')) {
            Schema::create('mp_vendor_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->unsignedBigInteger('subscription_plan_id')->nullable()->index();
                $table->json('plan_data')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('tax_rate', 15, 4)->default(0);
                $table->text('billing_data')->nullable();
                $table->string('currency', 10)->nullable();
                $table->string('status', 60)->default('pending');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('auto_renew')->default(false);
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->string('charge_id', 191)->nullable();
                $table->string('payment_channel', 60)->nullable();
                $table->text('rejected_reason')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('renewed_from_id')->nullable();
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->string('created_by_type', 191)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscription_logs')) {
            Schema::create('mp_vendor_subscription_logs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('vendor_subscription_id')->index();
                $table->string('type', 60);
                $table->text('data')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscription_notifications')) {
            Schema::create('mp_vendor_subscription_notifications', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('vendor_subscription_id')->index();
                $table->string('type', 60)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscription_invoices')) {
            Schema::create('mp_vendor_subscription_invoices', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('vendor_subscription_id')->index();
                $table->string('code', 60)->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('status', 60)->default('pending');
                $table->timestamps();
            });
        }

        // Workstream D5 tables: contact fields, abandoned carts, global options,
        // order returns, store locators, and the shipment/license columns the
        // panel screens read.
        if (! Schema::hasTable('contact_custom_fields')) {
            Schema::create('contact_custom_fields', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('type', 60)->default('text');
                $table->string('placeholder')->nullable();
                $table->boolean('required')->default(false);
                $table->string('status', 60)->default('published');
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('contact_custom_field_options')) {
            Schema::create('contact_custom_field_options', function (Blueprint $table): void {
                $table->id();
                $table->string('custom_field_id', 36);
                $table->string('label')->nullable();
                $table->string('value')->nullable();
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_cart')) {
            Schema::create('ec_cart', function (Blueprint $table): void {
                $table->string('identifier');
                $table->string('instance', 60)->default('cart');
                $table->longText('content')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->timestamps();
            });
        }

        // An earlier block creates ec_cart with only customer_id and instance.
        Schema::table('ec_cart', function (Blueprint $table): void {
            if (! Schema::hasColumn('ec_cart', 'content')) {
                $table->longText('content')->nullable();
            }

            if (! Schema::hasColumn('ec_cart', 'identifier')) {
                $table->string('identifier')->nullable();
            }
        });

        // Deleting an order cascades through the metadata rows the module stores.
        if (! Schema::hasTable('ec_order_metadata')) {
            Schema::create('ec_order_metadata', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('key', 120)->nullable();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('ec_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('ec_orders', 'proof_file')) {
                $table->string('proof_file')->nullable();
            }
        });

        // ProductAttributeSet::categories() is a morphToMany pivot.
        if (! Schema::hasTable('ec_product_categorizables')) {
            Schema::create('ec_product_categorizables', function (Blueprint $table): void {
                $table->unsignedBigInteger('category_id')->index();
                $table->morphs('reference');
            });
        }

        if (! Schema::hasTable('ec_global_options')) {
            Schema::create('ec_global_options', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('option_type', 120)->default('dropdown');
                $table->boolean('required')->default(false);
                $table->boolean('price_per_product')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_global_option_value')) {
            Schema::create('ec_global_option_value', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('option_id')->index();
                $table->string('option_value')->nullable();
                $table->decimal('affect_price', 15, 2)->default(0);
                $table->string('affect_type', 20)->default('fixed');
                $table->integer('order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_returns')) {
            Schema::create('ec_order_returns', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 60)->nullable();
                $table->unsignedBigInteger('order_id')->index();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->text('reason')->nullable();
                $table->text('images')->nullable();
                $table->string('order_status', 60)->nullable();
                $table->string('return_status', 60)->default('pending');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_return_items')) {
            Schema::create('ec_order_return_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_return_id')->index();
                $table->unsignedBigInteger('order_product_id')->nullable();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->integer('qty')->default(0);
                $table->string('reason')->nullable();
                $table->string('return_status', 60)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_return_histories')) {
            Schema::create('ec_order_return_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_return_id')->index();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 120)->nullable();
                $table->text('description')->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_store_locators')) {
            Schema::create('ec_store_locators', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->nullable();
                $table->string('phone', 30)->nullable();
                $table->string('address')->nullable();
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('zip_code', 20)->nullable();
                $table->boolean('is_primary')->default(false);
                $table->boolean('is_shipping_location')->default(false);
                $table->timestamps();
            });
        }

        Schema::table('ec_shipments', function (Blueprint $table): void {
            if (! Schema::hasColumn('ec_shipments', 'cod_status')) {
                $table->string('cod_status', 60)->default('pending');
            }

            if (! Schema::hasColumn('ec_shipments', 'store_id')) {
                $table->unsignedBigInteger('store_id')->nullable();
            }

            if (! Schema::hasColumn('ec_shipments', 'price')) {
                $table->decimal('price', 15, 2)->default(0);
            }
        });

        Schema::table('ec_product_license_codes', function (Blueprint $table): void {
            if (! Schema::hasColumn('ec_product_license_codes', 'license_code')) {
                $table->string('license_code')->nullable();
            }

            if (! Schema::hasColumn('ec_product_license_codes', 'status')) {
                $table->string('status', 60)->default('available');
            }

            if (! Schema::hasColumn('ec_product_license_codes', 'assigned_order_product_id')) {
                $table->unsignedBigInteger('assigned_order_product_id')->nullable();
            }

            if (! Schema::hasColumn('ec_product_license_codes', 'assigned_at')) {
                $table->timestamp('assigned_at')->nullable();
            }
        });

        Schema::table('ec_product_attribute_sets', function (Blueprint $table): void {
            foreach ([
                'is_searchable' => 'boolean',
                'is_comparable' => 'boolean',
                'is_use_in_product_listing' => 'boolean',
                'use_image_from_product_variation' => 'boolean',
            ] as $column => $type) {
                if (! Schema::hasColumn('ec_product_attribute_sets', $column)) {
                    $table->{$type}($column)->default(false);
                }
            }
        });
    }
}
