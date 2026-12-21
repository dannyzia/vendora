<?php

namespace Ashikul\MultiCourier\Http\Controllers;

use Ashikul\MultiCourier\Models\FraudCheck;
use Ashikul\MultiCourier\Models\Shipment;
use Ashikul\MultiCourier\Services\PathaoService;
use Ashikul\MultiCourier\Services\CarrybeeService;
use Ashikul\MultiCourier\Services\LicenseService;
use Ashikul\MultiCourier\Support\Config;
use Ashikul\MultiCourier\Support\Phone;
use Ashikul\MultiCourier\Support\PluginVersion;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Ecommerce\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SettingsController extends BaseController
{
    public function dashboard(LicenseService $license)
    {
        page_title()->setTitle('Multi Courier BD');

        return view('plugins/multi-courier::dashboard.index', [
            'shipmentCount' => Shipment::query()->count(),
            'steadfastCount' => Shipment::query()->where('courier', 'steadfast')->count(),
            'pathaoCount' => Shipment::query()->where('courier', 'pathao')->count(),
            'fraudCount' => FraudCheck::query()->count(),
            'licenseActive' => $license->isActive(),
            'sendRemaining' => $license->remainingCourierSends(),
            'fraudRemaining' => $license->remainingFraudChecks(),
        ]);
    }

    public function page(string $section)
    {
        $titles = [
            'steadfast' => 'Steadfast Courier',
            'pathao' => 'Pathao Courier',
            'carrybee' => 'Carrybee Courier',
            'paperfly' => 'Paperfly Courier',
            'redx' => 'RedX Courier',
            'bd-courier' => 'BD Courier Fraud Check',
            'settings' => 'Courier API Settings',
        ];

        abort_unless(isset($titles[$section]), 404);
        page_title()->setTitle($titles[$section]);

        if (in_array($section, ['steadfast', 'pathao', 'carrybee', 'paperfly', 'redx'], true)) {
            $query = Order::query()->with(['shippingAddress', 'products']);

            // Botble stores abandoned/incomplete checkout rows in the same orders table.
            // Only show checkout-completed orders when the current Ecommerce schema supports it.
            $table = (new Order())->getTable();
            if (Schema::hasColumn($table, 'is_finished')) {
                $query->where('is_finished', 1);
            } elseif (Schema::hasColumn($table, 'completed_at')) {
                $query->whereNotNull('completed_at');
            }

            $search = trim((string) request('q'));
            if ($search !== '') {
                $digits = preg_replace('/\D+/', '', $search);
                $query->where(function ($builder) use ($search, $digits): void {
                    $builder->where('code', 'like', '%' . $search . '%');
                    if ($digits !== '') {
                        $builder->orWhere('id', (int) $digits);
                    }
                    $builder->orWhereHas('shippingAddress', function ($address) use ($search, $digits): void {
                        $address->where('name', 'like', '%' . $search . '%')
                            ->orWhere('phone', 'like', '%' . ($digits !== '' ? $digits : $search) . '%');
                    });
                });
            }

            $status = trim((string) request('status'));
            if ($status !== '') {
                $query->where('status', $status);
            }

            $orders = $query->latest('id')->paginate(20)->withQueryString();

            $shipments = Shipment::query()
                ->where('courier', $section)
                ->whereIn('order_id', $orders->getCollection()->pluck('id'))
                ->get()
                ->keyBy('order_id');

            $phones = $orders->getCollection()
                ->map(fn ($order) => Phone::normalize((string) ($order->shippingAddress?->phone ?: $order->user?->phone ?: '')))
                ->filter(fn ($phone) => Phone::validBd($phone))
                ->unique()
                ->values();

            $fraudChecks = FraudCheck::query()
                ->whereIn('phone', $phones)
                ->latest('id')
                ->get()
                ->unique('phone')
                ->keyBy('phone');

            return view('plugins/multi-courier::couriers.index', [
                'courier' => $section,
                'orders' => $orders,
                'shipments' => $shipments,
                'isReady' => Config::enabled($section),
                'fraudChecks' => $fraudChecks,
                'fraudReady' => Config::enabled('fraud'),
                'lastAutoSyncAt' => (int) setting('multi_courier_auto_sync_last_run', 0),
                'pluginVersion' => PluginVersion::current(),
            ]);
        }

        if ($section === 'bd-courier') {
            return view('plugins/multi-courier::fraud.index', [
                'checks' => FraudCheck::query()->latest('id')->paginate(20),
                'isReady' => Config::enabled('fraud'),
            ]);
        }

        return view('plugins/multi-courier::settings.index', [
            'steadfastReady' => Config::steadfastReady(),
            'pathaoReady' => Config::pathaoReady(),
            'fraudReady' => Config::fraudReady(),
            'genericReady' => fn (string $service) => Config::genericReady($service),
            'carrybeeReady' => Config::carrybeeReady(),
            'courierEnabled' => fn (string $service) => Config::userEnabled($service),
            'pluginVersion' => PluginVersion::current(),
        ]);
    }


    public function orderSidebar(string $reference)
    {
        $numeric = (int) preg_replace('/\D+/', '', $reference);
        $candidateIds = array_values(array_unique(array_filter([
            $numeric,
            $numeric > 10000000 ? $numeric - 10000000 : null,
        ], fn ($value) => is_int($value) && $value > 0)));

        $order = Order::query()->whereIn('id', $candidateIds)->first();

        abort_unless($order, 404, 'Order not found for Multi Courier sidebar.');

        return response()->json([
            'html' => view('plugins/multi-courier::partials.order-sidebar', compact('order'))->render(),
        ]);
    }

    public function updateLegacy(Request $request)
    {
        // Older cached plugin views posted every settings field to one route.
        // Save only the sections that are present, while preserving blank secrets.
        $sections = [];

        if ($request->hasAny(['steadfast_enabled', 'steadfast_api_key', 'steadfast_secret_key', 'steadfast_base_url', 'steadfast_tracking_url_pattern'])) {
            $sections[] = 'steadfast';
        }

        if ($request->hasAny(['pathao_enabled', 'pathao_client_id', 'pathao_client_secret', 'pathao_username', 'pathao_password', 'pathao_store_id', 'pathao_base_url', 'pathao_delivery_type', 'pathao_item_type', 'pathao_tracking_url_pattern'])) {
            $sections[] = 'pathao';
        }

        if ($request->hasAny(['carrybee_enabled', 'carrybee_environment', 'carrybee_client_id', 'carrybee_client_secret', 'carrybee_client_context', 'carrybee_store_id', 'carrybee_delivery_type', 'carrybee_product_type', 'carrybee_tracking_url_pattern'])) {
            $sections[] = 'carrybee';
        }

        if ($request->hasAny(['fraud_url', 'fraud_token'])) {
            $sections[] = 'bd-courier';
        }

        if ($request->hasAny(['default_weight', 'product_weight_unit', 'auto_sync_enabled', 'auto_sync_interval', 'auto_sync_batch', 'sync_order_status', 'status_map_pending', 'status_map_in_transit', 'status_map_delivered', 'status_map_returned', 'status_map_cancelled'])) {
            $sections[] = 'general';
        }

        if ($sections === []) {
            return redirect()
                ->route('multi-courier.page', ['section' => 'settings'])
                ->withErrors(['settings' => 'No settings fields were submitted.']);
        }

        foreach ($sections as $section) {
            $this->persistSection($request, $section);
        }

        return redirect()
            ->route('multi-courier.page', ['section' => 'settings'])
            ->with('success_msg', 'Courier settings saved successfully.');
    }

    public function updateSection(Request $request, string $section)
    {
        abort_unless(in_array($section, ['steadfast', 'pathao', 'carrybee', 'paperfly', 'redx', 'bd-courier', 'general'], true), 404);

        $this->persistSection($request, $section);

        $label = match ($section) {
            'steadfast' => 'Steadfast',
            'pathao' => 'Pathao',
            'carrybee' => 'Carrybee',
            'paperfly' => 'Paperfly',
            'redx' => 'RedX',
            'bd-courier' => 'BD Courier',
            'general' => 'General',
        };

        return redirect()
            ->route('multi-courier.page', ['section' => 'settings'])
            ->with('success_msg', $label . ' settings saved successfully.');
    }

    private function persistSection(Request $request, string $section): void
    {
        $rules = match ($section) {
            'steadfast' => [
                'steadfast_enabled' => ['nullable', 'boolean'],
                'steadfast_api_key' => ['nullable', 'string', 'max:500'],
                'steadfast_secret_key' => ['nullable', 'string', 'max:500'],
                'steadfast_base_url' => ['nullable', 'url', 'max:500'],
                'steadfast_tracking_url_pattern' => ['nullable', 'string', 'max:1000'],
            ],
            'pathao' => [
                'pathao_enabled' => ['nullable', 'boolean'],
                'pathao_client_id' => ['nullable', 'string', 'max:500'],
                'pathao_client_secret' => ['nullable', 'string', 'max:500'],
                'pathao_username' => ['nullable', 'string', 'max:500'],
                'pathao_password' => ['nullable', 'string', 'max:1000'],
                'pathao_base_url' => ['nullable', 'url', 'max:500'],
                'pathao_delivery_type' => ['nullable', 'integer', 'min:1'],
                'pathao_item_type' => ['nullable', 'integer', 'min:1'],
                'pathao_tracking_url_pattern' => ['nullable', 'string', 'max:1000'],
            ],
            'carrybee' => [
                'carrybee_enabled' => ['nullable', 'boolean'],
                'carrybee_environment' => ['required', 'in:production,sandbox'],
                'carrybee_client_id' => ['nullable', 'string', 'max:500'],
                'carrybee_client_secret' => ['nullable', 'string', 'max:1000'],
                'carrybee_client_context' => ['nullable', 'string', 'max:1000'],
            ],
            'paperfly', 'redx' => [
                $section . '_enabled' => ['nullable', 'boolean'],
                $section . '_api_key' => ['nullable', 'string', 'max:2000'],
                $section . '_base_url' => ['nullable', 'url', 'max:1000'],
                $section . '_send_endpoint' => ['nullable', 'string', 'max:500'],
                $section . '_status_endpoint' => ['nullable', 'string', 'max:500'],
                $section . '_tracking_url_pattern' => ['nullable', 'string', 'max:1000'],
            ],
            'bd-courier' => [
                'fraud_url' => ['required', 'url', 'max:1000'],
                'fraud_token' => ['nullable', 'string', 'max:2000'],
            ],
            'general' => [
                'default_weight' => ['required', 'numeric', 'min:0.001', 'max:200'],
                'product_weight_unit' => ['required', 'in:g,kg'],
                'auto_sync_enabled' => ['nullable', 'boolean'],
                'auto_sync_interval' => ['required', 'integer', 'in:1,5,10,15,30,60,120,360,720,1440'],
                'auto_sync_batch' => ['required', 'integer', 'min:10', 'max:500'],
                'sync_order_status' => ['nullable', 'boolean'],
                'status_map_pending' => ['nullable', 'string', 'max:60'],
                'status_map_in_transit' => ['nullable', 'string', 'max:60'],
                'status_map_delivered' => ['nullable', 'string', 'max:60'],
                'status_map_returned' => ['nullable', 'string', 'max:60'],
                'status_map_cancelled' => ['nullable', 'string', 'max:60'],
            ],
        };

        $data = validator($request->only(array_keys($rules)), $rules)->validate();

        // A courier may be saved as an incomplete draft while disabled. Once the
        // Enable switch is on, validate the effective configuration, including
        // previously saved secret values that intentionally stay blank in the form.
        $this->validateEnabledSection($request, $section, $data);

        if ($section === 'steadfast') {
            $data['steadfast_enabled'] = $request->boolean('steadfast_enabled');
        }

        if ($section === 'pathao') {
            $data['pathao_enabled'] = $request->boolean('pathao_enabled');
        }
        if ($section === 'general') {
            $data['auto_sync_enabled'] = $request->boolean('auto_sync_enabled');
            $data['sync_order_status'] = $request->boolean('sync_order_status');
        }
        if (in_array($section, ['carrybee', 'paperfly', 'redx'], true)) {
            $data[$section . '_enabled'] = $request->boolean($section . '_enabled');
        }

        if ($section === 'carrybee') {
            // Keep Carrybee setup intentionally simple: only the official three credentials
            // are user-managed. Everything else is internal/automatic.
            $data['carrybee_delivery_type'] = 1;
            $data['carrybee_product_type'] = 1;
            $data['carrybee_tracking_url_pattern'] = 'https://carrybee.com/track';
        }

        $secretKeys = ['steadfast_secret_key', 'pathao_client_secret', 'pathao_password', 'fraud_token', 'carrybee_client_secret', 'paperfly_api_key', 'redx_api_key'];
        foreach ($data as $key => $value) {
            if (in_array($key, $secretKeys, true) && ($value === null || $value === '')) {
                continue;
            }

            if ($value !== null) {
                setting()->set('multi_courier_' . $key, $value);
            }
        }

        if ($section === 'bd-courier') {
            setting()->set('multi_courier_fraud_method', 'POST');
            setting()->set('multi_courier_fraud_phone_key', 'phone');
            setting()->set('multi_courier_fraud_auth_mode', 'bearer');
        }

        setting()->save();

        // Persist enable switches directly as well. Botble's settings repository can
        // retain stale values while the dashboard menu is built in the same process;
        // the menu reads these rows directly, so this guarantees immediate sync.
        $enabledField = match ($section) {
            'steadfast' => 'steadfast_enabled',
            'pathao' => 'pathao_enabled',
            'carrybee', 'paperfly', 'redx' => $section . '_enabled',
            default => null,
        };

        if ($enabledField !== null) {
            DB::table('settings')->updateOrInsert(
                ['key' => 'multi_courier_' . $enabledField],
                ['value' => $request->boolean($enabledField) ? '1' : '0']
            );
        }

        if ($section === 'pathao') {
            Cache::forget('multi_courier_pathao_token');
            setting()->set('multi_courier_pathao_store_id', null)->save();
        }

        if ($section === 'carrybee') {
            // Credentials/environment may point to a different Carrybee account.
            // Force an automatic store refresh on the next connection/use.
            setting()->set('multi_courier_carrybee_store_id', null)->save();
        }
    }

    public function testPathao(Request $request, PathaoService $pathao)
    {
        try {
            $clientId = trim((string) $request->input('pathao_client_id'));
            $clientSecret = trim((string) ($request->input('pathao_client_secret') ?: setting('multi_courier_pathao_client_secret')));
            $username = trim((string) $request->input('pathao_username'));
            $password = (string) ($request->input('pathao_password') ?: setting('multi_courier_pathao_password'));
            $baseUrl = trim((string) ($request->input('pathao_base_url') ?: setting('multi_courier_pathao_base_url', 'https://api-hermes.pathao.com/aladdin/api/v1')));

            if ($clientId === '' || $clientSecret === '' || $username === '' || $password === '') {
                throw new \RuntimeException('Pathao Client ID, Client Secret, Username and Password are required. Please re-enter Secret/Password once if this is the first save.');
            }

            // Test the exact submitted values first. This avoids stale setting-cache values.
            $result = $pathao->testWithCredentials([
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'username' => $username,
                'password' => $password,
                'base_url' => $baseUrl,
            ]);

            // Persist only after the real API test succeeds.
            setting()->set('multi_courier_pathao_enabled', $request->boolean('pathao_enabled'));
            setting()->set('multi_courier_pathao_client_id', $clientId);
            setting()->set('multi_courier_pathao_client_secret', $clientSecret);
            setting()->set('multi_courier_pathao_username', $username);
            setting()->set('multi_courier_pathao_password', $password);
            setting()->set('multi_courier_pathao_base_url', $baseUrl);
            setting()->set('multi_courier_pathao_delivery_type', (int) ($request->input('pathao_delivery_type') ?: 48));
            setting()->set('multi_courier_pathao_item_type', (int) ($request->input('pathao_item_type') ?: 2));
            setting()->set('multi_courier_pathao_store_id', (int) $result['store_id']);
            setting()->set('multi_courier_pathao_tracking_url_pattern', trim((string) $request->input('pathao_tracking_url_pattern')));
            setting()->save();
            Cache::forget('multi_courier_pathao_token');

            return redirect()
                ->route('multi-courier.page', ['section' => 'settings'])
                ->with('success_msg', 'Pathao connected successfully. Store: ' . $result['store_name'] . ' (ID: ' . $result['store_id'] . ').');
        } catch (\Throwable $e) {
            return redirect()
                ->route('multi-courier.page', ['section' => 'settings'])
                ->withInput($request->except(['pathao_client_secret', 'pathao_password']))
                ->withErrors(['pathao' => $e->getMessage()]);
        }
    }

    public function testCarrybee(Request $request, CarrybeeService $carrybee)
    {
        try {
            $clientId = trim((string) $request->input('carrybee_client_id'));
            $clientSecret = trim((string) ($request->input('carrybee_client_secret') ?: setting('multi_courier_carrybee_client_secret')));
            $clientContext = trim((string) $request->input('carrybee_client_context'));
            $environment = $request->input('carrybee_environment') === 'sandbox' ? 'sandbox' : 'production';

            if ($clientId === '' || $clientSecret === '' || $clientContext === '') {
                throw new \RuntimeException('Carrybee Client ID, Client Secret and Client Context are required. Re-enter the secret once if this is the first save.');
            }

            $result = $carrybee->testWithCredentials([
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'client_context' => $clientContext,
                'environment' => $environment,
            ]);

            $storeId = (string) ($result['store_id'] ?? '');
            if ($storeId === '') {
                throw new \RuntimeException('Carrybee credentials are valid, but no pickup store was found. Create a store in Carrybee first, then enter its Store ID.');
            }

            setting()->set('multi_courier_carrybee_enabled', $request->boolean('carrybee_enabled'));
            setting()->set('multi_courier_carrybee_environment', $environment);
            setting()->set('multi_courier_carrybee_client_id', $clientId);
            setting()->set('multi_courier_carrybee_client_secret', $clientSecret);
            setting()->set('multi_courier_carrybee_client_context', $clientContext);
            setting()->set('multi_courier_carrybee_store_id', $storeId);
            setting()->set('multi_courier_carrybee_delivery_type', 1);
            setting()->set('multi_courier_carrybee_product_type', 1);
            setting()->set('multi_courier_carrybee_tracking_url_pattern', 'https://carrybee.com/track');
            setting()->save();
            DB::table('settings')->updateOrInsert(['key' => 'multi_courier_carrybee_enabled'], ['value' => $request->boolean('carrybee_enabled') ? '1' : '0']);

            $storeName = trim((string) ($result['store_name'] ?? ''));
            $message = 'Carrybee connected successfully. Store ID: ' . $storeId;
            if ($storeName !== '') {
                $message .= ' (' . $storeName . ')';
            }

            return redirect()->route('multi-courier.page', ['section' => 'settings'])->with('success_msg', $message . '.');
        } catch (\Throwable $e) {
            return redirect()
                ->route('multi-courier.page', ['section' => 'settings'])
                ->withInput($request->except(['carrybee_client_secret']))
                ->withErrors(['carrybee' => $e->getMessage()]);
        }
    }

    private function validateEnabledSection(Request $request, string $section, array $data): void
    {
        $enabled = match ($section) {
            'steadfast' => $request->boolean('steadfast_enabled'),
            'pathao' => $request->boolean('pathao_enabled'),
            'carrybee', 'paperfly', 'redx' => $request->boolean($section . '_enabled'),
            default => false,
        };

        if (! $enabled) {
            return;
        }

        $effective = static function (string $field, array $submitted): string {
            $value = trim((string) ($submitted[$field] ?? ''));

            if ($value !== '') {
                return $value;
            }

            return trim((string) setting('multi_courier_' . $field));
        };

        $errors = [];

        if ($section === 'steadfast') {
            foreach ([
                'steadfast_api_key' => 'API Key',
                'steadfast_secret_key' => 'Secret Key',
                'steadfast_base_url' => 'Base URL',
            ] as $field => $label) {
                if ($effective($field, $data) === '') {
                    $errors[$field] = "{$label} is required when Steadfast is enabled.";
                }
            }
        } elseif ($section === 'pathao') {
            foreach ([
                'pathao_client_id' => 'Client ID',
                'pathao_client_secret' => 'Client Secret',
                'pathao_username' => 'Merchant Username',
                'pathao_password' => 'Merchant Password',
                'pathao_base_url' => 'Base URL',
            ] as $field => $label) {
                if ($effective($field, $data) === '') {
                    $errors[$field] = "{$label} is required when Pathao is enabled.";
                }
            }
        } elseif ($section === 'carrybee') {
            foreach ([
                'carrybee_client_id' => 'Client ID',
                'carrybee_client_secret' => 'Client Secret',
                'carrybee_client_context' => 'Client Context',
            ] as $field => $fieldLabel) {
                if ($effective($field, $data) === '') {
                    $errors[$field] = "{$fieldLabel} is required when Carrybee is enabled.";
                }
            }
        } elseif (in_array($section, ['paperfly', 'redx'], true)) {
            $label = $section === 'paperfly' ? 'Paperfly' : 'RedX';
            foreach ([
                $section . '_api_key' => 'API Key / Token',
                $section . '_base_url' => 'Base URL',
                $section . '_send_endpoint' => 'Create Order Endpoint',
                $section . '_status_endpoint' => 'Status Endpoint',
            ] as $field => $fieldLabel) {
                if ($effective($field, $data) === '') {
                    $errors[$field] = "{$fieldLabel} is required when {$label} is enabled.";
                }
            }
            $baseUrl = $effective($section . '_base_url', $data);
            if ($baseUrl !== '' && preg_match('~(^|\.)example\.(com|org|net)(/|$)~i', (string) parse_url($baseUrl, PHP_URL_HOST))) {
                $errors[$section . '_base_url'] = "Enter the real {$label} API Base URL; the example URL cannot be used.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

}
