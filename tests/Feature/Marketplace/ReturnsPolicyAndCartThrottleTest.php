<?php

namespace Tests\Feature\Marketplace;

use App\Models\PolicyAcceptance;
use Botble\Ecommerce\Forms\Fronts\Auth\RegisterForm;
use Botble\Ecommerce\Models\Customer;
use Botble\Marketplace\Events\NewVendorRegistered;
use Botble\Marketplace\Forms\Fronts\BecomeVendorForm;
use Botble\Marketplace\Http\Requests\Fronts\BecomeVendorRequest;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Tests\Support\BotbleTestCase;

class ReturnsPolicyAndCartThrottleTest extends BotbleTestCase
{
    private const SYNTHETIC_IP = '203.0.113.25';

    protected function setUp(): void
    {
        parent::setUp();

        $migration = require database_path('migrations/2026_12_23_000001_create_sg_policy_acceptances_table.php');
        $migration->up();

        app('router')->getRoutes()->refreshNameLookups();
    }

    public function test_customer_registration_with_is_vendor_0_succeeds_without_returns_policy_checkbox(): void
    {
        $rules = apply_filters('ecommerce_customer_registration_form_validation_rules', [
            'is_vendor' => ['nullable', 'in:0,1'],
        ]);

        $this->assertArrayHasKey(
            'accept_returns_policy',
            $rules,
            'The returns policy rule must be added when marketplace vendor registration is enabled.'
        );

        $validator = Validator::make(['is_vendor' => 0], $rules);

        $this->assertFalse(
            $validator->fails(),
            'Customer registration with is_vendor=0 must pass without accept_returns_policy: '
                .$validator->errors()->toJson()
        );
    }

    public function test_direct_vendor_registration_is_vendor_1_fails_without_checkbox_and_persists_version_3_0_when_accepted(): void
    {
        $rules = apply_filters('ecommerce_customer_registration_form_validation_rules', [
            'is_vendor' => ['nullable', 'in:0,1'],
        ]);

        $this->assertArrayHasKey('accept_returns_policy', $rules);

        $syntheticShop = [
            'is_vendor' => 1,
            'shop_name' => 'Synthetic Vendor Shop',
            'shop_phone' => '01700000000',
            'shop_url' => 'synthetic-vendor-shop',
        ];

        $withoutCheckbox = Validator::make($syntheticShop, $rules);

        $this->assertTrue($withoutCheckbox->fails(), 'Vendor registration must fail without the checkbox.');
        $this->assertTrue(
            $withoutCheckbox->errors()->has('accept_returns_policy'),
            'Vendor registration must fail on accept_returns_policy.'
        );

        $withCheckbox = Validator::make($syntheticShop + ['accept_returns_policy' => '1'], $rules);

        $this->assertFalse(
            $withCheckbox->fails(),
            'Vendor registration must pass with accept_returns_policy=1: '.$withCheckbox->errors()->toJson()
        );

        $customerId = $this->createTestCustomer(['is_vendor' => true]);
        $storeId = $this->createTestStore($customerId);

        $customer = Customer::query()->findOrFail($customerId);

        event(new NewVendorRegistered($customer));

        $this->assertDatabaseCount('sg_policy_acceptances', 1);

        $acceptance = PolicyAcceptance::query()->firstOrFail();

        $this->assertSame($customerId, (int) $acceptance->customer_id);
        $this->assertSame($storeId, (int) $acceptance->store_id);
        $this->assertSame('3.0', $acceptance->policy_version);
        $this->assertNotNull($acceptance->accepted_at);
    }

    public function test_become_vendor_post_requires_checkbox_and_records_acceptance(): void
    {
        $customerId = $this->createTestCustomer();
        $this->createTestStore($customerId);

        $this->assertFalse(PolicyAcceptance::hasAccepted($customerId, '3.0'));

        $request = BecomeVendorRequest::create('/customer/become-vendor', 'POST');

        $rules = apply_filters('core_request_rules', [], $request);

        $this->assertArrayHasKey('accept_returns_policy', $rules);
        $this->assertSame(['required', 'accepted'], $rules['accept_returns_policy']);

        $this->assertTrue(
            Validator::make([], ['accept_returns_policy' => $rules['accept_returns_policy']])->fails(),
            'POST become-vendor must fail when accept_returns_policy is missing.'
        );

        $this->assertTrue(
            Validator::make(['accept_returns_policy' => '0'], ['accept_returns_policy' => $rules['accept_returns_policy']])->fails(),
            'POST become-vendor must fail when accept_returns_policy is 0.'
        );

        $customer = Customer::query()->findOrFail($customerId);

        event(new NewVendorRegistered($customer));

        $this->assertTrue(PolicyAcceptance::hasAccepted($customerId, '3.0'));
    }

    public function test_become_vendor_put_document_reupload_succeeds_when_already_accepted(): void
    {
        $customerId = $this->createTestCustomer();
        $customer = Customer::query()->findOrFail($customerId);

        PolicyAcceptance::query()->create([
            'customer_id' => $customerId,
            'store_id' => null,
            'policy_version' => '3.0',
            'accepted_at' => now(),
        ]);

        $this->actingAs($customer, 'customer');

        $request = BecomeVendorRequest::create('/customer/become-vendor', 'PUT');

        $rules = apply_filters('core_request_rules', [], $request);

        $this->assertArrayNotHasKey(
            'accept_returns_policy',
            $rules,
            'PUT document re-upload must not require accept_returns_policy when version 3.0 is already accepted.'
        );
    }

    public function test_register_form_field_renders_inside_vendor_wrapper_and_become_vendor_field_hidden_when_already_accepted(): void
    {
        $customerId = $this->createTestCustomer();
        $customer = Customer::query()->findOrFail($customerId);

        $this->actingAs($customer, 'customer');

        $formBeforeAcceptance = BecomeVendorForm::create();

        $this->assertArrayHasKey(
            'accept_returns_policy',
            $formBeforeAcceptance->getFields(),
            'BecomeVendorForm must show accept_returns_policy before acceptance.'
        );

        PolicyAcceptance::query()->create([
            'customer_id' => $customerId,
            'store_id' => null,
            'policy_version' => '3.0',
            'accepted_at' => now(),
        ]);

        $formAfterAcceptance = BecomeVendorForm::create();

        $this->assertArrayNotHasKey(
            'accept_returns_policy',
            $formAfterAcceptance->getFields(),
            'BecomeVendorForm must hide accept_returns_policy after version 3.0 acceptance.'
        );

        $registerFieldNames = array_keys(RegisterForm::create()->getFields());

        $this->assertContains(
            'accept_returns_policy',
            $registerFieldNames,
            'RegisterForm must include accept_returns_policy when vendor registration is enabled.'
        );

        $policyIndex = array_search('accept_returns_policy', $registerFieldNames, true);
        $openIndex = array_search('openVendorWrapper', $registerFieldNames, true);
        $closeIndex = array_search('closeVendorWrapper', $registerFieldNames, true);

        $this->assertNotFalse($openIndex, 'RegisterForm must include openVendorWrapper.');
        $this->assertNotFalse($closeIndex, 'RegisterForm must include closeVendorWrapper.');
        $this->assertGreaterThan($openIndex, $policyIndex, 'accept_returns_policy must sit after openVendorWrapper.');
        $this->assertLessThan($closeIndex, $policyIndex, 'accept_returns_policy must sit before closeVendorWrapper.');
    }

    public function test_cart_mutation_routes_return_429_after_60_requests_per_minute_while_get_cart_is_unthrottled(): void
    {
        $limiter = RateLimiter::limiter('sg-cart');

        $this->assertNotNull($limiter, 'The named sg-cart rate limiter must be defined.');

        $mutatingRoutes = [
            'public.cart.add-by-url',
            'public.cart.add-to-cart',
            'public.cart.update',
            'public.cart.remove',
            'public.cart.destroy',
        ];

        foreach ($mutatingRoutes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, 'Route '.$routeName.' must exist.');
            $this->assertContains(
                'throttle:sg-cart',
                $route->middleware(),
                'Route '.$routeName.' must carry the throttle:sg-cart middleware.'
            );
        }

        $getCartRoute = Route::getRoutes()->getByName('public.cart');

        $this->assertNotNull($getCartRoute, 'Route public.cart must exist.');
        $this->assertNotContains(
            'throttle:sg-cart',
            $getCartRoute->middleware(),
            'GET /cart must not carry the throttle:sg-cart middleware.'
        );

        $sessionIdA = str_repeat('a', 40);
        $sessionIdB = str_repeat('b', 40);

        $requestA = $this->makeSessionRequest($sessionIdA);
        $requestB = $this->makeSessionRequest($sessionIdB);

        $this->assertSame(
            self::SYNTHETIC_IP,
            $requestA->ip(),
            'Synthetic requests must share the same IP.'
        );
        $this->assertSame($requestA->ip(), $requestB->ip());

        $limitA = $limiter($requestA);
        $limitB = $limiter($requestB);

        $this->assertSame(60, $limitA->maxAttempts);
        $this->assertSame(60, $limitA->decaySeconds);
        $this->assertSame('session:'.$sessionIdA, $limitA->key);
        $this->assertSame('session:'.$sessionIdB, $limitB->key);

        $keyA = 'sg-cart:'.$limitA->key;
        $keyB = 'sg-cart:'.$limitB->key;

        RateLimiter::clear($keyA);
        RateLimiter::clear($keyB);

        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $this->assertFalse(
                RateLimiter::tooManyAttempts($keyA, $limitA->maxAttempts),
                'Session A must be allowed on attempt '.$attempt.'.'
            );
            RateLimiter::hit($keyA, $limitA->decaySeconds);
        }

        $this->assertTrue(
            RateLimiter::tooManyAttempts($keyA, $limitA->maxAttempts),
            'Session A must be throttled on the 61st attempt within the minute.'
        );

        $this->assertFalse(
            RateLimiter::tooManyAttempts($keyB, $limitB->maxAttempts),
            'Session B must keep an independent bucket and stay unthrottled.'
        );

        RateLimiter::hit($keyB, $limitB->decaySeconds);

        $this->assertFalse(
            RateLimiter::tooManyAttempts($keyB, $limitB->maxAttempts),
            'Session B must stay under its own limit.'
        );

        RateLimiter::clear($keyA);
        RateLimiter::clear($keyB);
    }

    private function makeSessionRequest(string $sessionId): Request
    {
        $session = new Store('synthetic-session', new ArraySessionHandler(60));
        $session->setId($sessionId);
        $session->start();

        $request = Request::create('/cart/update', 'POST', [], [], [], [
            'REMOTE_ADDR' => self::SYNTHETIC_IP,
        ]);

        $request->setLaravelSession($session);
        $request->setUserResolver(static fn () => null);

        return $request;
    }
}
