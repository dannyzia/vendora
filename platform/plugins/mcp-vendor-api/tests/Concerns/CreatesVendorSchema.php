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
