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

        if (Schema::hasTable('ec_reviews') && ! Schema::hasColumn('ec_reviews', 'comment')) {
            Schema::table('ec_reviews', function (Blueprint $table): void {
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('customer_name')->nullable();
                $table->string('customer_email')->nullable();
                $table->integer('star')->default(5);
                $table->text('comment')->nullable();
                $table->text('images')->nullable();
                $table->string('badge_type')->nullable();
            });
        }

        if (Schema::hasTable('ec_product_up_sale_relations') && ! Schema::hasColumn('ec_product_up_sale_relations', 'price')) {
            Schema::table('ec_product_up_sale_relations', function (Blueprint $table): void {
                $table->boolean('is_variant')->default(false);
                $table->decimal('price', 15)->default(0)->nullable();
                $table->string('price_type')->default('fixed');
                $table->boolean('apply_to_all_variations')->default(true);
            });
        }

        if (Schema::hasTable('ec_product_cross_sale_relations') && ! Schema::hasColumn('ec_product_cross_sale_relations', 'price')) {
            Schema::table('ec_product_cross_sale_relations', function (Blueprint $table): void {
                $table->boolean('is_variant')->default(false);
                $table->decimal('price', 15)->default(0)->nullable();
                $table->string('price_type')->default('fixed');
                $table->boolean('apply_to_all_variations')->default(true);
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
        if (Schema::hasTable('mp_stores') && ! Schema::hasColumn('mp_stores', 'vacation_mode')) {
            Schema::table('mp_stores', function (Blueprint $table): void {
                $table->string('slug')->nullable();
                $table->boolean('is_verified')->default(false);
                $table->timestamp('verified_at')->nullable();
                $table->boolean('vacation_mode')->default(false);
                $table->string('vacation_message', 500)->nullable();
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

        if (Schema::hasTable('ec_customers') && ! Schema::hasColumn('ec_customers', 'vendor_verified_at')) {
            Schema::table('ec_customers', function (Blueprint $table): void {
                $table->timestamp('vendor_verified_at')->nullable();
                $table->text('vendor_info')->nullable();
                $table->text('private_notes')->nullable();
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
