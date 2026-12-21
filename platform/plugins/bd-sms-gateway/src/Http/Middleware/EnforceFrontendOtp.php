<?php

namespace Ashikul\BdSmsGateway\Http\Middleware;

use Botble\Base\Facades\BaseHelper;
use Ashikul\BdSmsGateway\Services\OtpService;
use Ashikul\BdSmsGateway\Services\PhoneNormalizer;
use Ashikul\BdSmsGateway\Services\RequestPhoneResolver;
use Ashikul\BdSmsGateway\Services\SettingsRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnforceFrontendOtp
{
    public function __construct(
        private SettingsRepository $settings,
        private RequestPhoneResolver $phoneResolver,
        private PhoneNormalizer $phones,
        private OtpService $otp,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->bool('otp_enabled', true)) {
            return $next($request);
        }

        $routeName = (string) optional($request->route())->getName();
        $path = trim($request->path(), '/');

        // This middleware is registered globally so storefront auth routes are
        // always covered. The Botble control panel must never participate in
        // customer OTP authentication, even when its route name contains
        // "login" or the administrator changes the admin URL prefix.
        if ($this->isAdminRequest($routeName, $path)) {
            return $next($request);
        }

        if ($request->isMethod('GET')) {
            $response = $next($request);

            if ($this->isOtpAuthPage($routeName, $path)) {
                return $this->replaceWithPhoneAuthPage($request, $response);
            }

            return $response;
        }

        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        if ((string) $this->settings->get('auth_mode', $this->settings->bool('phone_auth_enabled', true) ? 'otp_only' : 'standard') !== 'otp_only'
            && $this->isRegistrationRequest($routeName, $path)
            && $this->settings->bool('registration_otp')) {
            return $this->verifyRequest($request, $next, 'registration', 'bd_sms_otp_token');
        }

        if ($this->isCheckoutRequest($request, $routeName, $path) && $this->settings->bool('checkout_otp')) {
            return $this->verifyCheckout($request, $next);
        }

        return $next($request);
    }

    private function isOtpAuthPage(string $routeName, string $path): bool
    {
        if ((string) $this->settings->get('auth_mode', $this->settings->bool('phone_auth_enabled', true) ? 'otp_only' : 'standard') !== 'otp_only') {
            return false;
        }

        $routeName = strtolower($routeName);
        $path = strtolower(trim($path, '/'));

        // Route-name matching is intentionally customer-scoped. A broad
        // `contains(login)` check also matches Botble's backend login route.
        $isCustomerAuthRoute = str_contains($routeName, 'customer.login')
            || str_contains($routeName, 'customer.register')
            || str_contains($routeName, 'customer.auth')
            || str_contains($routeName, 'ecommerce.login')
            || str_contains($routeName, 'ecommerce.register');

        $isStorefrontAuthPath = preg_match('#^(login|register|sign-in|signin|sign-up|signup)/?$#', $path) === 1
            || preg_match('#^customer/(login|register|auth|sign-in|signin|sign-up|signup)/?$#', $path) === 1;

        return $isCustomerAuthRoute || $isStorefrontAuthPath;
    }

    private function isAdminRequest(string $routeName, string $path): bool
    {
        $routeName = strtolower($routeName);
        $path = strtolower(trim($path, '/'));

        try {
            $adminPrefix = strtolower(trim((string) BaseHelper::getAdminPrefix(), '/'));

            if ($adminPrefix !== '' && ($path === $adminPrefix || str_starts_with($path, $adminPrefix . '/'))) {
                return true;
            }
        } catch (Throwable) {
            // Keep a conservative route-name fallback if Botble cannot resolve
            // the configured prefix during very early middleware execution.
        }

        return str_contains($routeName, 'admin.')
            || str_starts_with($routeName, 'admin')
            || str_contains($routeName, 'core.auth')
            || str_contains($routeName, 'access.login');
    }

    private function replaceWithPhoneAuthPage(Request $request, Response $response): Response
    {
        if (! method_exists($response, 'setContent')) {
            return $response;
        }

        try {
            $fragment = view('plugins/bd-sms-gateway::frontend.phone-auth-fragment-v300', [
                'config' => [
                    'codeLength' => (int) $this->settings->get('otp_length', 6),
                    'resendCooldown' => (int) $this->settings->get('otp_resend_cooldown', 60),
                    'requestUrl' => route('bd-sms.frontend.otp.request'),
                    'verifyUrl' => route('bd-sms.frontend.otp.verify'),
                    'completePhoneAuthUrl' => route('bd-sms.frontend.otp.complete-phone-auth'),
                    'homeUrl' => url('/'),
                ],
            ])->render();

            $html = (string) $response->getContent();
            if (stripos($html, '</body>') !== false) {
                $html = preg_replace('/<\/body>/i', $fragment . '</body>', $html, 1) ?: $html;
            } else {
                $html .= $fragment;
            }

            $response->setContent($html);
            $response->headers->remove('Content-Length');
        } catch (Throwable) {
        }

        return $response;
    }

    private function verifyCheckout(Request $request, Closure $next): Response
    {
        $phone = $this->phoneResolver->resolve($request);

        if (! $phone) {
            return $next($request);
        }

        try {
            $phone = $this->phones->normalize($phone);
        } catch (Throwable $exception) {
            return $this->failure($request, $exception->getMessage());
        }

        $minimum = (float) $this->settings->get('checkout_min_total', 0);
        $total = $this->resolveOrderTotal($request);

        if ($minimum > 0 && $total !== null && $total < $minimum) {
            return $next($request);
        }

        if ($this->settings->bool('skip_verified_checkout', true)
            && $this->authenticatedCustomerOwnsVerifiedPhone($request, $phone)) {
            return $next($request);
        }

        return $this->verifyRequest($request, $next, 'checkout', 'bd_sms_checkout_token', $phone);
    }

    private function verifyRequest(
        Request $request,
        Closure $next,
        string $purpose,
        string $tokenField,
        ?string $resolvedPhone = null,
    ): Response {
        $phone = $resolvedPhone ?: $this->phoneResolver->resolve($request);

        if (! $phone) {
            return $this->failure($request, 'A mobile number is required for OTP verification.');
        }

        try {
            $phone = $this->phones->normalize($phone);
        } catch (Throwable $exception) {
            return $this->failure($request, $exception->getMessage());
        }

        $token = (string) $request->input($tokenField, '');
        $sessionVerification = $request->session()->get('bd_sms_verified.' . $purpose, []);

        if ($token === '' && is_array($sessionVerification)) {
            $sessionPhoneHash = (string) ($sessionVerification['phone_hash'] ?? '');

            if ($sessionPhoneHash === hash('sha256', $phone)) {
                $token = (string) ($sessionVerification['token'] ?? '');
            }
        }

        // The registration/checkout transaction can still fail validation after
        // this middleware. Keep the token reusable until the customer/order is
        // actually created; the corresponding event listener consumes it.
        if (! $this->otp->validateToken($phone, $token, $purpose, false)) {
            return $this->failure($request, 'Please verify your mobile number with OTP before continuing.');
        }

        return $next($request);
    }

    private function isRegistrationRequest(string $routeName, string $path): bool
    {
        return str_contains($routeName, 'customer.register')
            || str_contains($routeName, 'customer.create')
            || preg_match('#(^|/)customer/register/?$#', $path) === 1
            || preg_match('#(^|/)register/?$#', $path) === 1;
    }

    private function isCheckoutRequest(Request $request, string $routeName, string $path): bool
    {
        $routeName = strtolower($routeName);
        $path = strtolower($path);

        if (! str_contains($routeName, 'checkout') && ! str_contains($path, 'checkout')) {
            return false;
        }

        // Checkout pages make several background POST requests while the user
        // changes an address, coupon, shipping method, or payment option. OTP
        // must only guard the final place-order request, not those AJAX calls.
        foreach ([
            'coupon',
            'shipping-method',
            'shipping_method',
            'available-shipping',
            'payment-method',
            'payment_method',
            'address/save',
            'address/update',
            'calculate',
            'refresh',
            'tax',
            'cart/update',
        ] as $backgroundFragment) {
            if (str_contains($routeName, $backgroundFragment) || str_contains($path, $backgroundFragment)) {
                return false;
            }
        }

        foreach ([
            'checkout.process',
            'checkout.store',
            'checkout.complete',
            'checkout.submit',
            'checkout.place-order',
            'checkout.order',
        ] as $finalRouteFragment) {
            if (str_contains($routeName, $finalRouteFragment)) {
                return true;
            }
        }

        if (preg_match('#(^|/)checkout/(process|store|complete|submit|place-order|order)/?$#', $path) === 1) {
            return true;
        }

        // Custom Botble themes sometimes post the final checkout form to the
        // bare /checkout URL. Requiring both a payment field and a phone keeps
        // this fallback narrow enough to avoid the usual AJAX update calls.
        return $request->hasAny(['payment_method', 'payment_channel'])
            && $this->phoneResolver->resolve($request) !== null;
    }

    private function resolveOrderTotal(Request $request): ?float
    {
        foreach (['amount', 'total', 'order_total', 'checkout_total'] as $key) {
            $value = $request->input($key);

            if (is_numeric($value)) {
                return (float) $value;
            }
        }

        return null;
    }

    private function authenticatedCustomerOwnsVerifiedPhone(Request $request, string $phone): bool
    {
        try {
            $customer = $request->user('customer');

            if (! $customer) {
                return false;
            }

            $customerPhone = data_get($customer, 'phone');

            if (! is_string($customerPhone) || $this->phones->normalize($customerPhone) !== $phone) {
                return false;
            }

            if (data_get($customer, 'phone_verified_at')) {
                return true;
            }

            return $this->otp->recentlyVerified($phone, 'registration')
                || $this->otp->recentlyVerified($phone, 'checkout');
        } catch (Throwable) {
            return false;
        }
    }

    private function failure(Request $request, string $message): Response
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'error' => true,
                'message' => $message,
                'errors' => ['phone' => [$message]],
            ], 422);
        }

        return redirect()->back()->withInput()->withErrors(['phone' => $message]);
    }
}
