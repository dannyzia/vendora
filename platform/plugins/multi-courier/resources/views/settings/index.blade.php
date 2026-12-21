@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    @if (session('success_msg'))
        <div class="alert alert-success alert-dismissible" role="alert">
            <div class="d-flex">
                <div>
                    <strong>Saved successfully.</strong>
                    <div class="text-secondary">{{ session('success_msg') }}</div>
                </div>
            </div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>Please check the highlighted fields.</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row justify-content-center">
        <div class="col-12 col-xl-10">
            <div class="mb-4">
                <div class="d-flex align-items-center gap-2 flex-wrap"><h2 class="mb-1">Courier API Settings</h2><span class="badge bg-primary-lt">Plugin v{{ $pluginVersion }}</span></div>
                <p class="text-secondary mb-0">Each courier has its own independent form and Save button. Saving one section will not change the others.</p>
            </div>

            {{-- Steadfast --}}
            {!! Form::open(['route' => ['multi-courier.settings.section', 'section' => 'steadfast'], 'method' => 'POST']) !!}
            <x-core::card class="mb-4">
                <x-core::card.header>
                    <div class="d-flex align-items-center justify-content-between w-100 gap-3">
                        <div>
                            <x-core::card.title>Steadfast API</x-core::card.title>
                            <div class="text-secondary small mt-1">Connect your Steadfast merchant account.</div>
                        </div>
                        <span class="badge bg-{{ $steadfastReady ? 'success' : 'secondary' }}-lt">
                            {{ $steadfastReady ? 'Configured' : 'Incomplete' }}
                        </span>
                    </div>
                </x-core::card.header>
                <x-core::card.body>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="steadfast_enabled" value="1" @checked($courierEnabled('steadfast'))>
                                <span class="form-check-label fw-semibold">Enable Steadfast</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">API Key</label>
                            <input class="form-control" name="steadfast_api_key" value="{{ old('steadfast_api_key', setting('multi_courier_steadfast_api_key')) }}" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Secret Key</label>
                            <input class="form-control" type="password" name="steadfast_secret_key" placeholder="Leave blank to keep current secret" autocomplete="new-password">
                            <div class="form-hint">The saved secret remains unchanged when left blank.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label required">Base URL</label>
                            <input class="form-control" name="steadfast_base_url" value="{{ old('steadfast_base_url', setting('multi_courier_steadfast_base_url', 'https://portal.packzy.com/api/v1')) }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Public Tracking URL Pattern</label>
                            <input class="form-control" name="steadfast_tracking_url_pattern" value="{{ old('steadfast_tracking_url_pattern', setting('multi_courier_steadfast_tracking_url_pattern')) }}" placeholder="https://courier.example/track/{tracking_code}">
                            <div class="form-hint">Optional. Used only when the API does not return a tracking link. Available placeholders: {tracking_code}, {consignment_id}.</div>
                        </div>
                    </div>
                </x-core::card.body>
                <x-core::card.footer>
                    <div class="d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit">
                            <x-core::icon name="ti ti-device-floppy" class="me-1" /> Save Steadfast Settings
                        </button>
                    </div>
                </x-core::card.footer>
            </x-core::card>
            {!! Form::close() !!}

            {{-- Pathao --}}
            {!! Form::open(['route' => ['multi-courier.settings.section', 'section' => 'pathao'], 'method' => 'POST']) !!}
            <x-core::card class="mb-4">
                <x-core::card.header>
                    <div class="d-flex align-items-center justify-content-between w-100 gap-3">
                        <div>
                            <x-core::card.title>Pathao API</x-core::card.title>
                            <div class="text-secondary small mt-1">Official token flow using Client ID, Client Secret, Merchant Username and Password. Store ID is detected automatically.</div>
                        </div>
                        <span class="badge bg-{{ $pathaoReady ? 'success' : 'secondary' }}-lt">{{ $pathaoReady ? 'Configured' : 'Incomplete' }}</span>
                    </div>
                </x-core::card.header>
                <x-core::card.body>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="pathao_enabled" value="1" @checked($courierEnabled('pathao'))>
                                <span class="form-check-label fw-semibold">Enable Pathao</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Client ID</label>
                            <input class="form-control" name="pathao_client_id" value="{{ old('pathao_client_id', setting('multi_courier_pathao_client_id')) }}" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Client Secret</label>
                            <input class="form-control" type="password" name="pathao_client_secret" placeholder="Leave blank to keep current secret" autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Merchant Username</label>
                            <input class="form-control" name="pathao_username" value="{{ old('pathao_username', setting('multi_courier_pathao_username')) }}" autocomplete="username" placeholder="Pathao merchant login username/email">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Merchant Password</label>
                            <input class="form-control" type="password" name="pathao_password" placeholder="Leave blank to keep current password" autocomplete="new-password">
                            <div class="form-hint">Required by Pathao's issue-token endpoint. Blank keeps the saved password.</div>
                        </div>
                        <div class="col-12">
                            <div class="alert alert-info mb-0">
                                Enter all four credentials, then use <strong>Test Pathao Connection</strong>. The plugin will issue a token and automatically save the first available Store ID.
                            </div>
                        </div>
                        <input type="hidden" name="pathao_base_url" value="{{ setting('multi_courier_pathao_base_url', 'https://api-hermes.pathao.com/aladdin/api/v1') }}">
                        <input type="hidden" name="pathao_delivery_type" value="{{ setting('multi_courier_pathao_delivery_type', 48) }}">
                        <input type="hidden" name="pathao_item_type" value="{{ setting('multi_courier_pathao_item_type', 2) }}">
                        <div class="col-12">
                            <label class="form-label">Public Tracking URL Pattern</label>
                            <input class="form-control" name="pathao_tracking_url_pattern" value="{{ old('pathao_tracking_url_pattern', setting('multi_courier_pathao_tracking_url_pattern')) }}" placeholder="https://courier.example/track/{tracking_code}">
                            <div class="form-hint">Optional fallback when Pathao API does not return a public tracking link.</div>
                        </div>
                    </div>
                </x-core::card.body>
                <x-core::card.footer>
                    <div class="d-flex justify-content-end gap-2 flex-wrap">
                        <button class="btn btn-outline-primary" type="submit" formaction="{{ route('multi-courier.settings.pathao.test') }}">
                            <x-core::icon name="ti ti-plug-connected" class="me-1" /> Save & Test Connection
                        </button>
                        <button class="btn btn-primary" type="submit">
                            <x-core::icon name="ti ti-device-floppy" class="me-1" /> Save Pathao Settings
                        </button>
                    </div>
                </x-core::card.footer>
            </x-core::card>
            {!! Form::close() !!}

            {{-- Carrybee: simple official API credential setup --}}
            {!! Form::open(['route' => ['multi-courier.settings.section', 'section' => 'carrybee'], 'method' => 'POST']) !!}
            <x-core::card class="mb-4">
                <x-core::card.header>
                    <div class="d-flex align-items-center justify-content-between w-100 gap-3">
                        <div>
                            <x-core::card.title>Carrybee API</x-core::card.title>
                            <div class="text-secondary small mt-1">Enter the three credentials shown in Carrybee Merchant → API Credentials. Store, endpoints and tracking are handled automatically.</div>
                        </div>
                        <span class="badge bg-{{ $carrybeeReady ? 'success' : 'secondary' }}-lt">{{ $carrybeeReady ? 'Configured' : 'Incomplete' }}</span>
                    </div>
                </x-core::card.header>
                <x-core::card.body>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="carrybee_enabled" value="1" @checked($courierEnabled('carrybee'))>
                                <span class="form-check-label fw-semibold">Enable Carrybee</span>
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Environment</label>
                            <select class="form-select" name="carrybee_environment">
                                <option value="production" @selected(old('carrybee_environment', setting('multi_courier_carrybee_environment', 'production')) === 'production')>Production</option>
                                <option value="sandbox" @selected(old('carrybee_environment', setting('multi_courier_carrybee_environment', 'production')) === 'sandbox')>Sandbox</option>
                            </select>
                            <div class="form-hint">Choose the same credential section you are copying from Carrybee.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Client ID</label>
                            <input class="form-control" name="carrybee_client_id" value="{{ old('carrybee_client_id', setting('multi_courier_carrybee_client_id')) }}" placeholder="Paste Client ID" autocomplete="off">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Client Secret</label>
                            <input class="form-control" type="password" name="carrybee_client_secret" placeholder="{{ setting('multi_courier_carrybee_client_secret') ? 'Saved — leave blank to keep it' : 'Paste Client Secret' }}" autocomplete="new-password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Client Context</label>
                            <input class="form-control" name="carrybee_client_context" value="{{ old('carrybee_client_context', setting('multi_courier_carrybee_client_context')) }}" placeholder="Paste Client Context" autocomplete="off">
                        </div>
                        <div class="col-12">
                            <div class="alert alert-info mb-0">
                                <strong>Nothing else is required.</strong> Pickup Store ID is detected automatically, delivery/product defaults are managed internally, and the public tracking page is <a href="https://carrybee.com/track" target="_blank" rel="noopener">carrybee.com/track</a>.
                            </div>
                        </div>
                    </div>
                </x-core::card.body>
                <x-core::card.footer>
                    <div class="d-flex justify-content-end gap-2 flex-wrap">
                        <button class="btn btn-outline-primary" type="submit" formaction="{{ route('multi-courier.settings.carrybee.test') }}">
                            <x-core::icon name="ti ti-plug-connected" class="me-1" /> Save & Test Connection
                        </button>
                        <button class="btn btn-primary" type="submit"><x-core::icon name="ti ti-device-floppy" class="me-1" /> Save Carrybee Settings</button>
                    </div>
                </x-core::card.footer>
            </x-core::card>
            {!! Form::close() !!}

            {{-- Other additional courier APIs: unchanged --}}
            @foreach(['paperfly' => 'Paperfly', 'redx' => 'RedX'] as $service => $label)
            {!! Form::open(['route' => ['multi-courier.settings.section', 'section' => $service], 'method' => 'POST']) !!}
            <x-core::card class="mb-4">
                <x-core::card.header><div class="d-flex justify-content-between w-100"><div><x-core::card.title>{{ $label }} API</x-core::card.title><div class="text-secondary small mt-1">Enable করলে শুধু তখনই side menu ও courier selector-এ দেখাবে।</div></div><span class="badge bg-{{ $genericReady($service) ? 'success' : 'secondary' }}-lt">{{ $genericReady($service) ? 'Configured' : 'Incomplete' }}</span></div></x-core::card.header>
                <x-core::card.body><div class="row g-3">
                    <div class="col-12"><label class="form-check form-switch"><input class="form-check-input" type="checkbox" name="{{ $service }}_enabled" value="1" @checked($courierEnabled($service))><span class="form-check-label fw-semibold">Enable {{ $label }}</span></label></div>
                    <div class="col-md-6"><label class="form-label required">API Key / Token</label><input class="form-control" type="password" name="{{ $service }}_api_key" placeholder="Leave blank to keep current key"></div>
                    <div class="col-md-6"><label class="form-label required">Base URL</label><input class="form-control" name="{{ $service }}_base_url" value="{{ old($service . '_base_url', setting('multi_courier_' . $service . '_base_url')) }}" placeholder="https://api.example.com"><div class="form-hint">Use the real merchant API URL. Example URLs cannot be enabled.</div></div>
                    <div class="col-md-6"><label class="form-label required">Create Order Endpoint</label><input class="form-control" name="{{ $service }}_send_endpoint" value="{{ old($service . '_send_endpoint', setting('multi_courier_' . $service . '_send_endpoint', '/orders')) }}"></div>
                    <div class="col-md-6"><label class="form-label required">Status Endpoint</label><input class="form-control" name="{{ $service }}_status_endpoint" value="{{ old($service . '_status_endpoint', setting('multi_courier_' . $service . '_status_endpoint', '/orders/{id}')) }}"><div class="form-hint">Use {id} where the consignment ID should appear.</div></div>
                    <div class="col-12"><label class="form-label">Public Tracking URL Pattern</label><input class="form-control" name="{{ $service }}_tracking_url_pattern" value="{{ old($service . '_tracking_url_pattern', setting('multi_courier_' . $service . '_tracking_url_pattern')) }}" placeholder="https://courier.example/track/{tracking_code}"><div class="form-hint">Optional fallback. Available placeholders: {tracking_code}, {consignment_id}.</div></div>
                </div></x-core::card.body>
                <x-core::card.footer><div class="d-flex justify-content-end"><button class="btn btn-primary" type="submit"><x-core::icon name="ti ti-device-floppy" class="me-1" /> Save {{ $label }} Settings</button></div></x-core::card.footer>
            </x-core::card>
            {!! Form::close() !!}
            @endforeach

            {{-- BD Courier: intentionally only API key and endpoint --}}
            {!! Form::open(['route' => ['multi-courier.settings.section', 'section' => 'bd-courier'], 'method' => 'POST']) !!}
            <x-core::card class="mb-4">
                <x-core::card.header>
                    <div class="d-flex align-items-center justify-content-between w-100 gap-3">
                        <div>
                            <x-core::card.title>BD Courier Fraud API</x-core::card.title>
                            <div class="text-secondary small mt-1">Only the API key and courier-check endpoint are required.</div>
                        </div>
                        <span class="badge bg-{{ $fraudReady ? 'success' : 'secondary' }}-lt">
                            {{ $fraudReady ? 'Configured' : 'Incomplete' }}
                        </span>
                    </div>
                </x-core::card.header>
                <x-core::card.body>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">API Key</label>
                            <input type="password" class="form-control" name="fraud_token" placeholder="Leave blank to keep current API key" autocomplete="new-password">
                            <div class="form-hint">Sent automatically as an Authorization Bearer token.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label required">Courier Check URL</label>
                            <input class="form-control" name="fraud_url" value="{{ old('fraud_url', setting('multi_courier_fraud_url', 'https://api.bdcourier.com/courier-check')) }}">
                        </div>
                    </div>
                </x-core::card.body>
                <x-core::card.footer>
                    <div class="d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit">
                            <x-core::icon name="ti ti-device-floppy" class="me-1" /> Save BD Courier Settings
                        </button>
                    </div>
                </x-core::card.footer>
            </x-core::card>
            {!! Form::close() !!}

            {{-- General --}}
            {!! Form::open(['route' => ['multi-courier.settings.section', 'section' => 'general'], 'method' => 'POST']) !!}
            <x-core::card>
                <x-core::card.header>
                    <div class="d-flex justify-content-between align-items-center w-100 gap-3 flex-wrap">
                        <div>
                            <x-core::card.title>General & Automatic Status Sync</x-core::card.title>
                            <div class="text-secondary small mt-1">Automatically poll courier APIs and keep Botble order statuses aligned.</div>
                        </div>
                        <span class="badge bg-primary-lt">v{{ $pluginVersion }}</span>
                    </div>
                </x-core::card.header>
                <x-core::card.body>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label required">Default parcel weight (kg)</label>
                            <input class="form-control" type="number" step="0.001" min="0.001" max="200" name="default_weight" value="{{ old('default_weight', setting('multi_courier_default_weight', 0.5)) }}">
                            <div class="text-secondary small mt-1">Used only when an order has no product weight.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Product catalog weight unit</label>
                            <select class="form-select" name="product_weight_unit">
                                <option value="g" @selected(old('product_weight_unit', setting('multi_courier_product_weight_unit', 'g')) === 'g')>Grams (g) — recommended for Botble</option>
                                <option value="kg" @selected(old('product_weight_unit', setting('multi_courier_product_weight_unit', 'g')) === 'kg')>Kilograms (kg)</option>
                            </select>
                        </div>

                        <div class="col-12"><hr class="my-2"></div>

                        <div class="col-md-6">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="auto_sync_enabled" value="1" @checked(filter_var(old('auto_sync_enabled', setting('multi_courier_auto_sync_enabled', true)), FILTER_VALIDATE_BOOLEAN))>
                                <span class="form-check-label fw-semibold">Enable automatic courier status sync</span>
                            </label>
                            <div class="form-hint">Runs through Laravel scheduler and also on normal requests when the configured interval is due.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="sync_order_status" value="1" @checked(filter_var(old('sync_order_status', setting('multi_courier_sync_order_status', true)), FILTER_VALIDATE_BOOLEAN))>
                                <span class="form-check-label fw-semibold">Update Botble order status automatically</span>
                            </label>
                            <div class="form-hint">Courier status is mapped to the Botble status values below.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Sync interval</label>
                            <select class="form-select" name="auto_sync_interval">
                                @foreach([1 => 'Every minute', 5 => 'Every 5 minutes', 10 => 'Every 10 minutes', 15 => 'Every 15 minutes', 30 => 'Every 30 minutes', 60 => 'Hourly', 120 => 'Every 2 hours', 360 => 'Every 6 hours', 720 => 'Every 12 hours', 1440 => 'Daily'] as $minutes => $label)
                                    <option value="{{ $minutes }}" @selected((int) old('auto_sync_interval', setting('multi_courier_auto_sync_interval', 10)) === $minutes)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label required">Shipments per sync run</label>
                            <input class="form-control" type="number" min="10" max="500" name="auto_sync_batch" value="{{ old('auto_sync_batch', setting('multi_courier_auto_sync_batch', 100)) }}">
                        </div>

                        <div class="col-12"><h4 class="mb-1 mt-2">Botble order status mapping</h4><div class="text-secondary small">Use status slugs supported by your Botble installation.</div></div>
                        <div class="col-md-4"><label class="form-label">Pending / submitted</label><input class="form-control" name="status_map_pending" value="{{ old('status_map_pending', setting('multi_courier_status_map_pending', 'pending')) }}"></div>
                        <div class="col-md-4"><label class="form-label">Picked / in transit</label><input class="form-control" name="status_map_in_transit" value="{{ old('status_map_in_transit', setting('multi_courier_status_map_in_transit', 'processing')) }}"></div>
                        <div class="col-md-4"><label class="form-label">Delivered</label><input class="form-control" name="status_map_delivered" value="{{ old('status_map_delivered', setting('multi_courier_status_map_delivered', 'completed')) }}"></div>
                        <div class="col-md-6"><label class="form-label">Returned</label><input class="form-control" name="status_map_returned" value="{{ old('status_map_returned', setting('multi_courier_status_map_returned', 'returned')) }}"></div>
                        <div class="col-md-6"><label class="form-label">Cancelled / failed</label><input class="form-control" name="status_map_cancelled" value="{{ old('status_map_cancelled', setting('multi_courier_status_map_cancelled', 'canceled')) }}"></div>
                    </div>
                </x-core::card.body>
                <x-core::card.footer>
                    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap w-100">
                        <span class="text-secondary small">Current plugin version: <strong>{{ $pluginVersion }}</strong></span>
                        <button class="btn btn-primary" type="submit"><x-core::icon name="ti ti-device-floppy" class="me-1" /> Save General Settings</button>
                    </div>
                </x-core::card.footer>
            </x-core::card>
            {!! Form::close() !!}
        </div>
    </div>
@endsection
