<?php

namespace Ashikul\BdSmsGateway\Http\Controllers;

use Ashikul\BdSmsGateway\Services\CustomerResolver;
use Ashikul\BdSmsGateway\Services\OtpService;
use Ashikul\BdSmsGateway\Services\PhoneNormalizer;
use Ashikul\BdSmsGateway\Services\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Throwable;

class FrontendOtpController extends Controller
{
    public function request(
        Request $request,
        OtpService $otp,
        CustomerResolver $customers,
        PhoneNormalizer $phones,
        SettingsRepository $settings,
    ): JsonResponse {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'purpose' => ['required', Rule::in(['phone_auth', 'registration', 'login', 'password_reset', 'checkout'])],
        ]);

        $purpose = $data['purpose'];

        if (! $this->purposeEnabled($purpose, $settings)) {
            return response()->json(['success' => false, 'message' => 'This OTP feature is disabled.'], 422);
        }

        try {
            $phone = $phones->normalize($data['phone']);

            if (in_array($purpose, ['login', 'password_reset'], true) && ! $customers->phoneExists($phone)) {
                return response()->json(['success' => false, 'message' => 'No account was found with this mobile number.'], 422);
            }

            $record = $otp->request($phone, $purpose, $request->ip() ?: 'unknown', [
                'user_agent_hash' => hash('sha256', (string) $request->userAgent()),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'OTP sent successfully.',
                'request_id' => $record->uuid,
                'expires_at' => $record->expires_at->toIso8601String(),
                'resend_at' => $record->resend_available_at?->toIso8601String(),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function verify(Request $request, OtpService $otp, PhoneNormalizer $phones): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'min:4', 'max:8'],
            'purpose' => ['required', Rule::in(['phone_auth', 'registration', 'login', 'password_reset', 'checkout'])],
        ]);

        try {
            $phone = $phones->normalize($data['phone']);
            $token = $otp->verifyAndIssueToken($phone, $data['code'], $data['purpose']);

            if (! $token) {
                return response()->json(['success' => false, 'message' => 'The OTP is invalid, expired, or has reached its attempt limit.'], 422);
            }

            $request->session()->put('bd_sms_verified.' . $data['purpose'], [
                'phone_hash' => hash('sha256', $phone),
                'token' => $token,
                'verified_at' => now()->timestamp,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Mobile number verified successfully.',
                'verification_token' => $token,
            ]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function completePhoneAuth(
        Request $request,
        OtpService $otp,
        CustomerResolver $customers,
        PhoneNormalizer $phones,
    ): JsonResponse {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'verification_token' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
        ]);

        try {
            $phone = $phones->normalize($data['phone']);

            if (! $otp->validateToken($phone, $data['verification_token'], 'phone_auth', true)) {
                return response()->json(['success' => false, 'message' => 'OTP verification has expired. Please request a new code.'], 422);
            }

            $customer = $customers->findOrCreateByPhone($phone);
            if (! $customer) {
                return response()->json(['success' => false, 'message' => 'Customer account could not be created.'], 422);
            }

            auth('customer')->login($customer, (bool) ($data['remember'] ?? true));
            $otp->rememberVerified($phone, 'phone_auth', $customer);
            $request->session()->regenerate();

            return response()->json([
                'success' => true,
                'message' => $customer->wasRecentlyCreated ? 'Account created successfully.' : 'Login successful.',
                'created' => (bool) $customer->wasRecentlyCreated,
                'redirect' => $this->customerDashboardUrl(),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }


    public function resolveTrackingIdentity(Request $request, PhoneNormalizer $phones): JsonResponse
    {
        $data = $request->validate([
            'identity' => ['required', 'string', 'max:190'],
            'order_number' => ['required', 'string', 'max:100'],
        ]);

        $identity = trim((string) $data['identity']);
        if (filter_var($identity, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => true, 'email' => $identity]);
        }

        try {
            $phone = $phones->normalize($identity);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => 'Enter a valid email address or Bangladesh mobile number.'], 422);
        }

        if (! class_exists('Botble\\Ecommerce\\Models\\Order')) {
            return response()->json(['success' => false, 'message' => 'Order tracking is unavailable.'], 422);
        }

        $orderClass = 'Botble\\Ecommerce\\Models\\Order';
        $rawOrder = ltrim(trim((string) $data['order_number']), '#');
        $numericOrder = preg_replace('/\D+/', '', $rawOrder) ?: $rawOrder;

        $query = $orderClass::query();
        $model = new $orderClass();
        $table = $model->getTable();
        $columns = array_values(array_filter(['id', 'code', 'order_code'], static fn (string $column): bool => Schema::hasColumn($table, $column)));

        $query->where(function ($builder) use ($columns, $rawOrder, $numericOrder): void {
            foreach ($columns as $index => $column) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $builder->{$method}($column, $column === 'id' ? $numericOrder : $rawOrder);
                if ($column !== 'id' && $numericOrder !== $rawOrder) {
                    $builder->orWhere($column, $numericOrder);
                }
            }
        });

        $order = $query->first();
        if (! $order) {
            return response()->json(['success' => false, 'message' => 'No order was found with that order number.'], 404);
        }

        foreach (['address', 'shippingAddress', 'billingAddress'] as $relation) {
            try {
                $order->loadMissing($relation);
            } catch (Throwable) {
            }
        }

        $storedPhone = (string) (data_get($order, 'address.phone')
            ?: data_get($order, 'shippingAddress.phone')
            ?: data_get($order, 'billingAddress.phone')
            ?: data_get($order, 'phone')
            ?: '');

        try {
            $storedPhone = $phones->normalize($storedPhone);
        } catch (Throwable) {
            $storedPhone = '';
        }

        if ($storedPhone === '' || ! hash_equals(hash('sha256', $storedPhone), hash('sha256', $phone))) {
            return response()->json(['success' => false, 'message' => 'The mobile number does not match this order.'], 422);
        }

        $email = (string) (data_get($order, 'address.email')
            ?: data_get($order, 'shippingAddress.email')
            ?: data_get($order, 'billingAddress.email')
            ?: data_get($order, 'email')
            ?: '');

        if ($email === '') {
            return response()->json(['success' => false, 'message' => 'This order has no email address available for native tracking.'], 422);
        }

        return response()->json(['success' => true, 'email' => $email]);
    }

    public function login(
        Request $request,
        OtpService $otp,
        CustomerResolver $customers,
        PhoneNormalizer $phones,
    ): JsonResponse {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'verification_token' => ['required', 'string', 'max:200'],
            'remember' => ['nullable', 'boolean'],
        ]);

        try {
            $phone = $phones->normalize($data['phone']);

            if (! $otp->validateToken($phone, $data['verification_token'], 'login', true)) {
                return response()->json(['success' => false, 'message' => 'OTP verification has expired. Please try again.'], 422);
            }

            $customer = $customers->findByPhone($phone);

            if (! $customer) {
                return response()->json(['success' => false, 'message' => 'Customer account was not found.'], 422);
            }

            auth('customer')->login($customer, (bool) ($data['remember'] ?? false));
            $otp->rememberVerified($phone, 'login', $customer);
            $request->session()->regenerate();

            return response()->json([
                'success' => true,
                'message' => 'Login successful.',
                'redirect' => $this->customerDashboardUrl(),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function resetPassword(
        Request $request,
        OtpService $otp,
        CustomerResolver $customers,
        PhoneNormalizer $phones,
    ): JsonResponse {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'verification_token' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        try {
            $phone = $phones->normalize($data['phone']);

            if (! $otp->validateToken($phone, $data['verification_token'], 'password_reset', true)) {
                return response()->json(['success' => false, 'message' => 'OTP verification has expired. Please try again.'], 422);
            }

            $customer = $customers->findByPhone($phone);

            if (! $customer) {
                return response()->json(['success' => false, 'message' => 'Customer account was not found.'], 422);
            }

            $customer->forceFill(['password' => Hash::make($data['password'])])->save();
            $otp->rememberVerified($phone, 'password_reset', $customer);

            return response()->json([
                'success' => true,
                'message' => 'Your password has been changed successfully.',
                'redirect' => $this->customerLoginUrl(),
            ]);
        } catch (Throwable $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    private function purposeEnabled(string $purpose, SettingsRepository $settings): bool
    {
        return $settings->bool('otp_enabled', true) && match ($purpose) {
            'phone_auth' => (string) $settings->get('auth_mode', $settings->bool('phone_auth_enabled', true) ? 'otp_only' : 'standard') === 'otp_only',
            'registration' => $settings->bool('registration_otp'),
            'login' => $settings->bool('login_otp'),
            'password_reset' => $settings->bool('password_reset_otp'),
            'checkout' => $settings->bool('checkout_otp'),
            default => false,
        };
    }

    private function customerDashboardUrl(): string
    {
        foreach (['public.customer.overview', 'customer.overview'] as $routeName) {
            if (app('router')->has($routeName)) {
                return route($routeName);
            }
        }

        return url('/customer/overview');
    }

    private function customerLoginUrl(): string
    {
        foreach (['public.customer.login', 'customer.login'] as $routeName) {
            if (app('router')->has($routeName)) {
                return route($routeName);
            }
        }

        return url('/customer/login');
    }
}
