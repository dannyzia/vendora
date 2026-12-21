<?php

namespace Botble\McpAdminApi\Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables the panel-parity endpoints (workstreams D3 and D6 to D9) read.
 *
 * Columns mirror the plugin migrations the real application runs; only the
 * tables a feature test needs are created, and nothing here holds real data.
 */
trait CreatesPanelSchema
{
    protected function createPanelSchema(): void
    {
        if (! Schema::hasTable('audit_histories')) {
            Schema::create('audit_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('module', 60)->index();
                $table->text('request')->nullable();
                $table->string('action', 120);
                $table->text('user_agent')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->unsignedBigInteger('reference_user');
                $table->unsignedBigInteger('reference_id');
                $table->string('reference_name');
                $table->string('type', 20);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('contacts')) {
            Schema::create('contacts', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 60);
                $table->string('email', 60);
                $table->string('phone', 60)->nullable();
                $table->string('address', 120)->nullable();
                $table->string('subject', 120)->nullable();
                $table->longText('content');
                $table->string('status', 60)->default('unread');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('contact_replies')) {
            Schema::create('contact_replies', function (Blueprint $table): void {
                $table->id();
                $table->longText('message');
                $table->unsignedBigInteger('contact_id');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('simple_sliders')) {
            Schema::create('simple_sliders', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('key', 120);
                $table->string('description', 400)->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('simple_slider_items')) {
            Schema::create('simple_slider_items', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('simple_slider_id');
                $table->string('image');
                $table->string('title')->nullable();
                $table->string('link')->nullable();
                $table->text('description')->nullable();
                $table->integer('order')->unsigned()->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_logs')) {
            Schema::create('payment_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('payment_method');
                $table->longText('request')->nullable();
                $table->longText('response')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('media_folder_permissions')) {
            Schema::create('media_folder_permissions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('folder_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('permission', 20)->default('view');
                $table->unsignedBigInteger('granted_by')->nullable();
                $table->timestamps();
                $table->unique(['folder_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('rfqs')) {
            Schema::create('rfqs', function (Blueprint $table): void {
                $table->id();
                $table->string('reference_number', 50)->unique();
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->string('original_file')->nullable();
                $table->text('parsed_data')->nullable();
                $table->text('ai_generated_form')->nullable();
                $table->integer('quantity')->default(1);
                $table->string('quantity_unit', 50)->default('pieces');
                $table->decimal('target_price', 15, 2)->nullable();
                $table->string('currency', 3)->default('BDT');
                $table->text('specifications')->nullable();
                $table->text('custom_fields')->nullable();
                $table->string('delivery_location')->nullable();
                $table->date('required_by')->nullable();
                $table->text('shipping_terms')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->string('status', 60)->default('draft');
                $table->unsignedInteger('quote_count')->default(0);
                $table->unsignedInteger('view_count')->default(0);
                $table->unsignedBigInteger('awarded_quote_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('rfq_quotes')) {
            Schema::create('rfq_quotes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('rfq_id')->index();
                $table->unsignedBigInteger('store_id')->index();
                $table->decimal('unit_price', 15, 2);
                $table->decimal('total_price', 15, 2);
                $table->string('currency', 3)->default('BDT');
                $table->integer('quantity_available')->nullable();
                $table->integer('lead_time_days')->nullable();
                $table->text('notes')->nullable();
                $table->text('specifications')->nullable();
                $table->text('custom_responses')->nullable();
                $table->decimal('shipping_cost', 15, 2)->nullable();
                $table->string('shipping_method')->nullable();
                $table->date('valid_until')->nullable();
                $table->text('attachments')->nullable();
                $table->string('status', 60)->default('pending');
                $table->timestamps();
            });
        }

        Schema::table('ec_shipments', function (Blueprint $table): void {
            foreach (['shipment_id' => 'string', 'rate_id' => 'string', 'label_url' => 'string', 'metadata' => 'text'] as $column => $type) {
                if (! Schema::hasColumn('ec_shipments', $column)) {
                    $table->{$type}($column)->nullable();
                }
            }
        });

        Schema::table('mp_vendor_info', function (Blueprint $table): void {
            foreach (['signature' => 'string', 'tax_info' => 'text', 'payout_payment_method' => 'string'] as $column => $type) {
                if (! Schema::hasColumn('mp_vendor_info', $column)) {
                    $table->{$type}($column)->nullable();
                }
            }
        });

        if (! Schema::hasTable('fob_request_quotes')) {
            Schema::create('fob_request_quotes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('name');
                $table->string('email');
                $table->string('phone')->nullable();
                $table->string('company')->nullable();
                $table->integer('quantity')->default(1);
                $table->text('message')->nullable();
                $table->string('status')->default('pending');
                $table->text('admin_notes')->nullable();
                $table->timestamps();
            });
        }
    }
}
