<?php

namespace Botble\McpVendorApi\Tests\Concerns;

use Botble\McpAdminApi\Tests\Concerns\CreatesApiSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reuses the admin API test schema (identical ecommerce tables) and adds the
 * marketplace columns and tables the vendor surface needs.
 */
trait CreatesVendorSchema
{
    use CreatesApiSchema;

    protected function createVendorSchema(): void
    {
        $this->createApiSchema();

        $this->extendMarketplaceTables();
        $this->createMarketplaceTables();
        $this->extendCatalogTables();
        $this->extendOrderTables();
        $this->createOrderReturnTables();
        $this->createSpecificationTables();
        $this->createDocumentTables();
        $this->extendSharedTables();
    }

    /**
     * The shared admin schema now creates the coupon and subscription-invoice
     * tables itself, with fewer columns than the vendor endpoints write. Those
     * tables are topped up here, one guard per column, instead of being created a
     * second time (which the `hasTable` guard would skip, leaving the columns out).
     */
    protected function extendSharedTables(): void
    {
        if (Schema::hasTable('ec_discounts')) {
            Schema::table('ec_discounts', function (Blueprint $table): void {
                $this->addMissingColumns('ec_discounts', $table, [
                    'title' => static fn (Blueprint $table): mixed => $table->string('title', 120)->nullable(),
                    'start_date' => static fn (Blueprint $table): mixed => $table->dateTime('start_date')->nullable(),
                    'end_date' => static fn (Blueprint $table): mixed => $table->dateTime('end_date')->nullable(),
                    'quantity' => static fn (Blueprint $table): mixed => $table->integer('quantity')->nullable(),
                    'total_used' => static fn (Blueprint $table): mixed => $table->integer('total_used')->unsigned()->default(0),
                    'can_use_with_promotion' => static fn (Blueprint $table): mixed => $table->boolean('can_use_with_promotion')->default(false),
                    'can_use_with_flash_sale' => static fn (Blueprint $table): mixed => $table->boolean('can_use_with_flash_sale')->default(false),
                    'discount_on' => static fn (Blueprint $table): mixed => $table->string('discount_on', 20)->nullable(),
                    'product_quantity' => static fn (Blueprint $table): mixed => $table->integer('product_quantity')->nullable(),
                    'type_option' => static fn (Blueprint $table): mixed => $table->string('type_option', 100)->default('amount'),
                    'target' => static fn (Blueprint $table): mixed => $table->string('target', 100)->default('all-orders'),
                    'min_order_price' => static fn (Blueprint $table): mixed => $table->decimal('min_order_price', 15)->nullable(),
                    'apply_via_url' => static fn (Blueprint $table): mixed => $table->boolean('apply_via_url')->default(false),
                    'display_at_checkout' => static fn (Blueprint $table): mixed => $table->boolean('display_at_checkout')->default(false),
                    'description' => static fn (Blueprint $table): mixed => $table->text('description')->nullable(),
                ]);
            });
        }

        if (Schema::hasTable('mp_vendor_subscription_invoices')) {
            Schema::table('mp_vendor_subscription_invoices', function (Blueprint $table): void {
                $this->addMissingColumns('mp_vendor_subscription_invoices', $table, [
                    'code' => static fn (Blueprint $table): mixed => $table->string('code')->nullable(),
                    'vendor_subscription_id' => static fn (Blueprint $table): mixed => $table->unsignedBigInteger('vendor_subscription_id')->nullable(),
                    'customer_id' => static fn (Blueprint $table): mixed => $table->unsignedBigInteger('customer_id')->nullable(),
                    'title' => static fn (Blueprint $table): mixed => $table->string('title')->nullable(),
                    'description' => static fn (Blueprint $table): mixed => $table->text('description')->nullable(),
                    'sub_total' => static fn (Blueprint $table): mixed => $table->decimal('sub_total', 15, 2)->default(0),
                    'tax_rate' => static fn (Blueprint $table): mixed => $table->decimal('tax_rate', 8, 2)->default(0),
                    'tax_amount' => static fn (Blueprint $table): mixed => $table->decimal('tax_amount', 15, 2)->default(0),
                    'amount' => static fn (Blueprint $table): mixed => $table->decimal('amount', 15, 2)->default(0),
                    'currency' => static fn (Blueprint $table): mixed => $table->string('currency', 120)->nullable(),
                    'status' => static fn (Blueprint $table): mixed => $table->string('status', 60)->default('pending'),
                    'payment_id' => static fn (Blueprint $table): mixed => $table->unsignedBigInteger('payment_id')->nullable(),
                    'paid_at' => static fn (Blueprint $table): mixed => $table->timestamp('paid_at')->nullable(),
                    'billing_name' => static fn (Blueprint $table): mixed => $table->string('billing_name')->nullable(),
                    'billing_email' => static fn (Blueprint $table): mixed => $table->string('billing_email')->nullable(),
                    'billing_phone' => static fn (Blueprint $table): mixed => $table->string('billing_phone')->nullable(),
                    'billing_address' => static fn (Blueprint $table): mixed => $table->string('billing_address')->nullable(),
                    'billing_country' => static fn (Blueprint $table): mixed => $table->string('billing_country')->nullable(),
                    'billing_state' => static fn (Blueprint $table): mixed => $table->string('billing_state')->nullable(),
                    'billing_city' => static fn (Blueprint $table): mixed => $table->string('billing_city')->nullable(),
                    'billing_zip_code' => static fn (Blueprint $table): mixed => $table->string('billing_zip_code')->nullable(),
                    'billing_tax_id' => static fn (Blueprint $table): mixed => $table->string('billing_tax_id')->nullable(),
                ]);
            });
        }
    }

    /**
     * @param  array<string, callable(Blueprint): mixed>  $columns
     */
    protected function addMissingColumns(string $table, Blueprint $blueprint, array $columns): void
    {
        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn($table, $column)) {
                $add($blueprint);
            }
        }
    }

    /**
     * The order invoice relation and the metadata table the per-vendor locale is
     * stored in. Both are core tables the document and language endpoints read
     * through a model relation rather than a hand-written query.
     */
    protected function createDocumentTables(): void
    {
        if (! Schema::hasTable('ec_invoices')) {
            Schema::create('ec_invoices', function (Blueprint $table): void {
                $table->id();
                $table->string('code')->nullable();
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('company_name')->nullable();
                $table->string('company_logo')->nullable();
                $table->text('company_address')->nullable();
                $table->string('company_phone')->nullable();
                $table->string('company_email')->nullable();
                $table->string('company_tax_id')->nullable();
                $table->string('invoice_template')->nullable();
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->string('status')->nullable();
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('shipping_amount', 15, 2)->default(0);
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->timestamps();
            });
        }

        // The subscription checkout prefills billing from the vendor default address.
        if (! Schema::hasTable('ec_customer_addresses')) {
            Schema::create('ec_customer_addresses', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('country')->nullable();
                $table->string('state')->nullable();
                $table->string('city')->nullable();
                $table->string('address')->nullable();
                $table->string('zip_code')->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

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
    }

    /**
     * Product specification groups, their attributes and the tables that order
     * the groups on a product page. Options live in a text column, as in the real
     * schema, so the model's id-based option handling is exercised.
     */
    protected function createSpecificationTables(): void
    {
        if (! Schema::hasTable('ec_specification_groups')) {
            Schema::create('ec_specification_groups', function (Blueprint $table): void {
                $table->id();
                $table->nullableMorphs('author');
                $table->string('name');
                $table->string('description', 400)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_specification_attributes')) {
            Schema::create('ec_specification_attributes', function (Blueprint $table): void {
                $table->id();
                $table->nullableMorphs('author');
                $table->unsignedBigInteger('group_id');
                $table->string('name');
                $table->string('type', 20);
                $table->text('options')->nullable();
                $table->string('default_value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_specification_tables')) {
            Schema::create('ec_specification_tables', function (Blueprint $table): void {
                $table->id();
                $table->nullableMorphs('author');
                $table->string('name');
                $table->string('description', 400)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_specification_table_group')) {
            Schema::create('ec_specification_table_group', function (Blueprint $table): void {
                $table->unsignedBigInteger('table_id');
                $table->unsignedBigInteger('group_id');
                $table->tinyInteger('order')->default(0);

                $table->primary(['table_id', 'group_id']);
            });
        }

        if (! Schema::hasTable('ec_product_specification_attribute')) {
            Schema::create('ec_product_specification_attribute', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('attribute_id');
                $table->text('value')->nullable();
                $table->boolean('hidden')->default(false);
                $table->tinyInteger('order')->default(0);

                $table->primary(['product_id', 'attribute_id']);
            });
        }
    }

    /**
     * Order cancellation writes the two cancellation columns, and cash-on-delivery
     * tracking lives on the shipment row.
     */
    protected function extendOrderTables(): void
    {
        if (Schema::hasTable('ec_orders') && ! Schema::hasColumn('ec_orders', 'cancellation_reason')) {
            Schema::table('ec_orders', function (Blueprint $table): void {
                $table->string('cancellation_reason')->nullable();
            });
        }

        if (Schema::hasTable('ec_orders') && ! Schema::hasColumn('ec_orders', 'cancellation_reason_description')) {
            Schema::table('ec_orders', function (Blueprint $table): void {
                $table->text('cancellation_reason_description')->nullable();
            });
        }

        // The order edit form's staff-only note; the shared admin schema omits it.
        if (Schema::hasTable('ec_orders') && ! Schema::hasColumn('ec_orders', 'private_notes')) {
            Schema::table('ec_orders', function (Blueprint $table): void {
                $table->text('private_notes')->nullable();
            });
        }

        // The customer's transfer slip is a path on the local disk, never a public url.
        if (Schema::hasTable('ec_orders') && ! Schema::hasColumn('ec_orders', 'proof_file')) {
            Schema::table('ec_orders', function (Blueprint $table): void {
                $table->string('proof_file')->nullable();
            });
        }

        if (! Schema::hasTable('ec_order_metadata')) {
            Schema::create('ec_order_metadata', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('meta_key');
                $table->text('meta_value')->nullable();
                $table->timestamps();
            });
        }

        // The admin plugin's schema concern creates this table first in a shared suite,
        // without the metadata columns the vendor order screens read.
        if (Schema::hasTable('ec_order_metadata') && ! Schema::hasColumn('ec_order_metadata', 'meta_key')) {
            Schema::table('ec_order_metadata', function (Blueprint $table): void {
                $table->string('meta_key')->default('');
                $table->text('meta_value')->nullable();
            });
        }

        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'user_id')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->default(0);
            });
        }

        if (Schema::hasTable('ec_shipments') && ! Schema::hasColumn('ec_shipments', 'cod_status')) {
            Schema::table('ec_shipments', function (Blueprint $table): void {
                $table->string('cod_status', 120)->nullable();
            });
        }
    }

    protected function createOrderReturnTables(): void
    {
        if (! Schema::hasTable('ec_order_returns')) {
            Schema::create('ec_order_returns', function (Blueprint $table): void {
                $table->id();
                $table->string('code')->nullable();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->text('reason')->nullable();
                $table->text('images')->nullable();
                $table->string('order_status')->nullable();
                $table->string('return_status')->default('pending');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_return_items')) {
            Schema::create('ec_order_return_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_return_id');
                $table->unsignedBigInteger('order_product_id')->default(0);
                $table->unsignedBigInteger('product_id');
                $table->string('product_name')->nullable();
                $table->string('product_image')->nullable();
                $table->integer('qty')->default(1);
                $table->decimal('price', 15, 2)->default(0);
                $table->decimal('refund_amount', 15, 2)->nullable();
                $table->text('reason')->nullable();
                $table->timestamps();
            });
        }

        // Same collision as ec_order_metadata: a suite that boots both plugins creates this
        // table from the admin schema concern, which carries no product columns. Add each
        // missing column on its own so the guard never re-adds one that is already there.
        if (Schema::hasTable('ec_order_return_items')) {
            $missingReturnItemColumns = [
                'product_name' => fn (Blueprint $table) => $table->string('product_name')->nullable(),
                'product_image' => fn (Blueprint $table) => $table->string('product_image')->nullable(),
                'price' => fn (Blueprint $table) => $table->decimal('price', 15, 2)->default(0),
                'refund_amount' => fn (Blueprint $table) => $table->decimal('refund_amount', 15, 2)->nullable(),
                'reason' => fn (Blueprint $table) => $table->text('reason')->nullable(),
            ];

            foreach ($missingReturnItemColumns as $column => $add) {
                if (Schema::hasColumn('ec_order_return_items', $column)) {
                    continue;
                }

                Schema::table('ec_order_return_items', function (Blueprint $table) use ($add): void {
                    $add($table);
                });
            }
        }

        if (! Schema::hasTable('ec_order_return_histories')) {
            Schema::create('ec_order_return_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('order_return_id');
                $table->string('action');
                $table->string('description', 400)->nullable();
                $table->string('reason')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * The shared API schema carries the minimal ecommerce tables; the catalog and
     * communications endpoints read the full column set, so the missing columns and
     * tables are added here.
     */
    protected function extendCatalogTables(): void
    {
        // Activating or expiring a subscription republishes the products it hid.
        if (Schema::hasTable('ec_products') && ! Schema::hasColumn('ec_products', 'unpublished_by_subscription_at')) {
            Schema::table('ec_products', function (Blueprint $table): void {
                $table->timestamp('unpublished_by_subscription_at')->nullable();
            });
        }

        // The shared admin schema already creates ec_reviews.customer_id, so each
        // column is guarded on its own: one shared guard fails on the duplicate.
        if (Schema::hasTable('ec_reviews')) {
            Schema::table('ec_reviews', function (Blueprint $table): void {
                foreach ([
                    'customer_id' => static fn (Blueprint $table): mixed => $table->unsignedBigInteger('customer_id')->nullable(),
                    'customer_name' => static fn (Blueprint $table): mixed => $table->string('customer_name')->nullable(),
                    'customer_email' => static fn (Blueprint $table): mixed => $table->string('customer_email')->nullable(),
                    'star' => static fn (Blueprint $table): mixed => $table->integer('star')->default(5),
                    'comment' => static fn (Blueprint $table): mixed => $table->text('comment')->nullable(),
                    'images' => static fn (Blueprint $table): mixed => $table->text('images')->nullable(),
                    'badge_type' => static fn (Blueprint $table): mixed => $table->string('badge_type')->nullable(),
                ] as $column => $add) {
                    if (! Schema::hasColumn('ec_reviews', $column)) {
                        $add($table);
                    }
                }
            });
        }

        foreach (['ec_product_up_sale_relations', 'ec_product_cross_sale_relations'] as $relationTable) {
            if (! Schema::hasTable($relationTable)) {
                continue;
            }

            Schema::table($relationTable, function (Blueprint $table) use ($relationTable): void {
                if (! Schema::hasColumn($relationTable, 'is_variant')) {
                    $table->boolean('is_variant')->default(false);
                }

                if (! Schema::hasColumn($relationTable, 'price')) {
                    $table->decimal('price', 15)->default(0)->nullable();
                }

                if (! Schema::hasColumn($relationTable, 'price_type')) {
                    $table->string('price_type')->default('fixed');
                }

                if (! Schema::hasColumn($relationTable, 'apply_to_all_variations')) {
                    $table->boolean('apply_to_all_variations')->default(true);
                }
            });
        }

        if (! Schema::hasTable('ec_discounts')) {
            Schema::create('ec_discounts', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 120)->nullable();
                $table->string('code', 20)->unique()->nullable();
                $table->dateTime('start_date')->nullable();
                $table->dateTime('end_date')->nullable();
                $table->integer('quantity')->nullable();
                $table->integer('total_used')->unsigned()->default(0);
                $table->double('value')->nullable();
                $table->string('type', 60)->default('coupon')->nullable();
                $table->boolean('can_use_with_promotion')->default(false);
                $table->boolean('can_use_with_flash_sale')->default(false);
                $table->string('discount_on', 20)->nullable();
                $table->integer('product_quantity')->nullable();
                $table->string('type_option', 100)->default('amount');
                $table->string('target', 100)->default('all-orders');
                $table->decimal('min_order_price', 15)->nullable();
                $table->boolean('apply_via_url')->default(false);
                $table->boolean('display_at_checkout')->default(false);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->timestamps();
            });
        }

        $discountPivots = [
            'ec_discount_product_collections' => 'product_collection_id',
            'ec_discount_product_categories' => 'product_category_id',
            'ec_discount_customers' => 'customer_id',
            'ec_customer_used_coupons' => 'customer_id',
        ];

        foreach ($discountPivots as $pivotTable => $relatedColumn) {
            if (Schema::hasTable($pivotTable)) {
                continue;
            }

            Schema::create($pivotTable, function (Blueprint $blueprint) use ($relatedColumn): void {
                $blueprint->unsignedBigInteger('discount_id')->nullable();
                $blueprint->unsignedBigInteger($relatedColumn)->nullable();
            });
        }

        if (! Schema::hasTable('mp_messages')) {
            Schema::create('mp_messages', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->text('content')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function extendMarketplaceTables(): void
    {
        if (Schema::hasTable('mp_stores')) {
            Schema::table('mp_stores', function (Blueprint $table): void {
                // The admin schema already creates is_verified and verified_at, so every
                // column is guarded on its own; one shared guard fails on the first
                // duplicate column.
                if (! Schema::hasColumn('mp_stores', 'slug')) {
                    $table->string('slug')->nullable();
                }

                if (! Schema::hasColumn('mp_stores', 'is_verified')) {
                    $table->boolean('is_verified')->default(false);
                }

                if (! Schema::hasColumn('mp_stores', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable();
                }

                if (! Schema::hasColumn('mp_stores', 'vacation_mode')) {
                    $table->boolean('vacation_mode')->default(false);
                }

                if (! Schema::hasColumn('mp_stores', 'vacation_message')) {
                    $table->string('vacation_message', 500)->nullable();
                }
            });
        }

        if (Schema::hasTable('mp_vendor_info')) {
            Schema::table('mp_vendor_info', function (Blueprint $table): void {
                if (! Schema::hasColumn('mp_vendor_info', 'signature')) {
                    $table->string('signature')->nullable();
                }

                if (! Schema::hasColumn('mp_vendor_info', 'payout_payment_method')) {
                    $table->string('payout_payment_method', 60)->nullable();
                }

                if (! Schema::hasColumn('mp_vendor_info', 'tax_info')) {
                    $table->text('tax_info')->nullable();
                }
            });
        }

        if (Schema::hasTable('ec_customers')) {
            Schema::table('ec_customers', function (Blueprint $table): void {
                if (! Schema::hasColumn('ec_customers', 'vendor_verified_at')) {
                    $table->timestamp('vendor_verified_at')->nullable();
                }

                if (! Schema::hasColumn('ec_customers', 'vendor_info')) {
                    $table->text('vendor_info')->nullable();
                }

                if (! Schema::hasColumn('ec_customers', 'private_notes')) {
                    $table->text('private_notes')->nullable();
                }
            });
        }
    }

    protected function createMarketplaceTables(): void
    {
        if (! Schema::hasTable('mp_customer_revenues')) {
            Schema::create('mp_customer_revenues', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->decimal('sub_amount', 15, 2)->default(0);
                $table->decimal('fee', 15, 2)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('current_balance', 15, 2)->default(0);
                $table->string('currency', 120)->nullable();
                $table->text('description')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('type', 60)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_subscription_plans')) {
            Schema::create('mp_subscription_plans', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->decimal('price', 15, 2)->default(0);
                $table->integer('duration_value')->default(1);
                $table->string('duration_unit', 60)->nullable();
                $table->text('options')->nullable();
                $table->boolean('is_default')->default(false);
                $table->integer('order')->default(0);
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscription_invoices')) {
            Schema::create('mp_vendor_subscription_invoices', function (Blueprint $table): void {
                $table->id();
                $table->string('code')->nullable();
                $table->unsignedBigInteger('vendor_subscription_id')->nullable();
                $table->unsignedBigInteger('customer_id')->index();
                $table->string('title')->nullable();
                $table->text('description')->nullable();
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('tax_rate', 8, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->string('currency', 120)->nullable();
                $table->string('status', 60)->default('pending');
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->string('billing_name')->nullable();
                $table->string('billing_email')->nullable();
                $table->string('billing_phone')->nullable();
                $table->string('billing_address')->nullable();
                $table->string('billing_country')->nullable();
                $table->string('billing_state')->nullable();
                $table->string('billing_city')->nullable();
                $table->string('billing_zip_code')->nullable();
                $table->string('billing_tax_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscription_logs')) {
            Schema::create('mp_vendor_subscription_logs', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('vendor_subscription_id')->index();
                $table->string('type', 60);
                $table->json('data')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_vendor_subscriptions')) {
            Schema::create('mp_vendor_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->unsignedBigInteger('subscription_plan_id')->nullable();
                $table->text('plan_data')->nullable();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('tax_rate', 8, 2)->default(0);
                $table->text('billing_data')->nullable();
                $table->string('currency', 120)->nullable();
                $table->string('status', 60)->default('pending');
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('auto_renew')->default(false);
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->string('charge_id')->nullable();
                $table->string('payment_channel', 60)->nullable();
                $table->text('rejected_reason')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('renewed_from_id')->nullable();
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->string('created_by_type')->nullable();
                $table->timestamps();
            });
        }
    }
}
