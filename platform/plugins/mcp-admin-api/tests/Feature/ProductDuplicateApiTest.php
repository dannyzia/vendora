<?php

namespace Botble\McpAdminApi\Tests\Feature;

use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../Concerns/CreatesApiSchema.php';
require_once __DIR__.'/../TestCase.php';

/**
 * The panel's duplicate button: POST /products/{id}/duplicate.
 *
 * The copy itself is DuplicateProductService, which the admin panel uses too, so
 * these tests pin the wrapper (permission, idempotency, dry run, audit) and the
 * copy rules the service actually applies, not a second implementation of them.
 */
class ProductDuplicateApiTest extends TestCase
{
    /**
     * The audit table comes from the plugin's own migration, which the shared admin
     * harness does not run; without it AuditLogger fails silently and the audit
     * assertion below would prove nothing.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (Schema::hasTable('mcp_admin_audit_logs')) {
            return;
        }

        foreach ((array) glob(platform_path('plugins/mcp-admin-api/database/migrations/*.php')) as $file) {
            $migration = require $file;

            if (is_object($migration) && method_exists($migration, 'up')) {
                $migration->up();
            }
        }
    }

    protected function adminHeaders(): array
    {
        $admin = $this->makeAdmin(superUser: true);

        return $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write', 'mcp:delete']));
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    protected function keyed(array $headers, string $suffix): array
    {
        return array_merge($headers, ['Idempotency-Key' => $suffix.'-'.uniqid()]);
    }

    public function test_a_dry_run_plans_the_copy_and_writes_nothing(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct(['sku' => 'DUP-SOURCE']);

        $this->postJson('/api/v1/admin-mcp/products/'.$product->id.'/duplicate', [], $this->keyed($headers, 'duplicate-dry'))
            ->assertStatus(200)
            ->assertJsonPath('dry_run', true)
            ->assertJsonPath('source_id', $product->id)
            ->assertJsonPath('before.id', $product->id)
            ->assertJsonPath('data', null)
            ->assertJsonCount(6, 'plan.copied');

        $this->assertSame(1, DB::table('ec_products')->count());
        $this->assertSame(0, DB::table('slugs')->where('reference_type', Product::class)->count());
    }

    public function test_a_live_duplicate_copies_the_product_its_tags_and_a_fresh_slug(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct(['sku' => 'DUP-SOURCE', 'price' => 140, 'quantity' => 7]);

        $tagId = DB::table('ec_product_tags')->insertGetId([
            'name' => 'Summer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_product_tag_product')->insert([
            'product_id' => $product->id,
            'tag_id' => $tagId,
        ]);

        $response = $this->postJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/duplicate',
            ['dry_run' => false],
            $this->keyed($headers, 'duplicate-live')
        );

        $this->assertSame(200, $response->status(), $response->getContent());
        $response->assertJsonPath('dry_run', false)->assertJsonPath('source_id', $product->id);

        $copyId = (int) $response->json('data.id');

        $this->assertGreaterThan(0, $copyId);
        $this->assertNotSame($product->id, $copyId);
        $this->assertSame(2, DB::table('ec_products')->count());

        $copy = DB::table('ec_products')->where('id', $copyId)->first();

        // The panel keeps the name and status, bumps the sku and resets the views.
        $this->assertSame($product->name, $copy->name);
        $this->assertSame('published', $copy->status);
        $this->assertSame('DUP-SOURCE', $product->sku);
        $this->assertStringStartsWith('DUP-SOURCE-', (string) $copy->sku);
        $this->assertSame(5, strlen(substr((string) $copy->sku, strlen('DUP-SOURCE-'))));
        $this->assertSame(0, (int) $copy->views);
        $this->assertSame(140.0, (float) $copy->price);
        $this->assertSame(7, (int) $copy->quantity);
        $this->assertFalse((bool) $copy->is_variation);

        $this->assertSame(1, DB::table('ec_product_tag_product')->where('product_id', $copyId)->count());
        $this->assertSame(
            1,
            DB::table('slugs')->where('reference_type', Product::class)->where('reference_id', $copyId)->count()
        );

        // The source is untouched.
        $this->assertSame(1, DB::table('ec_product_tag_product')->where('product_id', $product->id)->count());
        $this->assertSame(
            0,
            DB::table('slugs')->where('reference_type', Product::class)->where('reference_id', $product->id)->count()
        );

        // The live copy is audited against the new product with the source state.
        $audit = DB::table('mcp_admin_audit_logs')
            ->where('target_type', 'product')
            ->where('target_id', $copyId)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame(0, (int) $audit->dry_run);
        $this->assertSame(200, (int) $audit->http_status);
    }

    public function test_replaying_an_idempotency_key_does_not_copy_twice(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct();
        $keyed = $this->keyed($headers, 'duplicate-replay');

        $first = $this->postJson('/api/v1/admin-mcp/products/'.$product->id.'/duplicate', ['dry_run' => false], $keyed);
        $second = $this->postJson('/api/v1/admin-mcp/products/'.$product->id.'/duplicate', ['dry_run' => false], $keyed);

        $this->assertSame(200, $first->status(), $first->getContent());
        $this->assertSame(200, $second->status(), $second->getContent());
        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(2, DB::table('ec_products')->count());
    }

    public function test_the_idempotency_key_is_required(): void
    {
        $headers = $this->adminHeaders();
        $product = $this->makeProduct();

        $this->postJson('/api/v1/admin-mcp/products/'.$product->id.'/duplicate', ['dry_run' => false], $headers)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(1, DB::table('ec_products')->count());
    }

    public function test_an_admin_without_the_products_duplicate_permission_is_refused(): void
    {
        $admin = $this->makeAdmin(superUser: false, permissions: ['products.index']);
        $headers = $this->authHeaders($this->tokenFor($admin, ['mcp:read', 'mcp:write']));
        $product = $this->makeProduct();

        $this->postJson(
            '/api/v1/admin-mcp/products/'.$product->id.'/duplicate',
            ['dry_run' => false],
            $this->keyed($headers, 'duplicate-denied')
        )
            ->assertStatus(403)
            ->assertJsonPath('code', 'missing_admin_permission')
            ->assertJsonPath('required_permission', 'products.duplicate');

        $this->assertSame(1, DB::table('ec_products')->count());
    }

    public function test_an_unknown_product_answers_404(): void
    {
        $headers = $this->adminHeaders();

        $this->postJson('/api/v1/admin-mcp/products/999999/duplicate', ['dry_run' => false], $this->keyed($headers, 'duplicate-missing'))
            ->assertStatus(404)
            ->assertJsonPath('code', 'product_not_found');
    }
}
