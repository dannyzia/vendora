<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\Ecommerce\Models\Shipment;
use Botble\Ecommerce\Models\ShipmentHistory;
use Botble\Ecommerce\Services\HandleShippingFeeService;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Setting\Supports\SettingStore;
use Botble\Shippo\Shippo;
use Botble\Support\Services\Cache\Cache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Ecommerce → Shipments → the Shippo screens (D3).
 *
 * The panel loads rates, re-quotes them, buys a label and edits the Shippo
 * settings through small ajax endpoints. This controller serves the same six
 * endpoints for an agent, but answers with JSON instead of rendered HTML.
 *
 * Buying a label spends money, so a live transaction needs
 * confirm_financial_action=true on top of dry_run=false and the idempotency
 * key. The Shippo API tokens are never written or returned here: a settings
 * write that names a token is rejected.
 */
class ShippoShipmentAdminController extends PanelController
{
    protected const PERMISSION = 'ecommerce.shipments.index';

    /** Settings this endpoint may write; API tokens are excluded on purpose. */
    protected const WRITABLE_SETTINGS = [
        'shipping_shippo_sandbox',
        'shipping_shippo_logging',
        'shipping_shippo_cache_response',
        'shipping_shippo_validate_address',
        'shipping_shippo_label_file_type',
    ];

    protected const SECRET_SETTINGS = [
        'shipping_shippo_test_key',
        'shipping_shippo_production_key',
    ];

    public function __construct(
        AuditLogger $auditLogger,
        IdempotencyService $idempotency,
        protected Shippo $shippo,
    ) {
        parent::__construct($auditLogger, $idempotency);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'shipment', $id)) {
            return $denied;
        }

        $shipment = Shipment::query()->with('order')->find($id);

        if (! $shipment) {
            return $this->errorResponse('shipment_not_found', sprintf('No shipment with id %d.', $id), 404, ['id' => $id]);
        }

        $remote = [];

        try {
            $remote = $this->shippo->retrieveShipment((string) $shipment->shipment_id);
        } catch (Throwable $exception) {
            return $this->errorResponse('shippo_unavailable', $exception->getMessage(), 502, ['id' => $id]);
        }

        return $this->ok([
            'shipment' => $this->shipmentSummary($shipment),
            'shippo' => $remote,
        ]);
    }

    public function rates(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'shipment', $id)) {
            return $denied;
        }

        $shipment = Shipment::query()->with('order')->find($id);

        if (! $shipment) {
            return $this->errorResponse('shipment_not_found', sprintf('No shipment with id %d.', $id), 404, ['id' => $id]);
        }

        try {
            $remote = $this->shippo->retrieveShipment((string) $shipment->shipment_id);
        } catch (Throwable $exception) {
            return $this->errorResponse('shippo_unavailable', $exception->getMessage(), 502, ['id' => $id]);
        }

        $rates = $this->shippo->sortRates((array) Arr::get($remote, 'rates', []));

        return $this->ok([
            'shipment' => $this->shipmentSummary($shipment),
            'rates' => array_values($rates),
            'selected_service' => $shipment->order?->shipping_option,
        ]);
    }

    public function updateRate(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'shipment', $id)) {
            return $denied;
        }

        $validated = $request->validate([
            'shipping_option' => ['required', 'string', 'max:255'],
            'rate_id' => ['nullable', 'string', 'max:255'],
            'shipment_id' => ['nullable', 'string', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $shipment = Shipment::query()->with('order')->find($id);

        if (! $shipment) {
            return $this->reject($request, 'shipment', $id, 'shipment_not_found', sprintf('No shipment with id %d.', $id), 404, [], $key);
        }

        $dryRun = $this->isDryRun($request);
        $before = [
            'shipping_option' => $shipment->order?->shipping_option,
            'rate_id' => $shipment->rate_id,
            'shipment_id' => $shipment->shipment_id,
        ];
        $after = array_filter([
            'shipping_option' => $validated['shipping_option'],
            'rate_id' => $validated['rate_id'] ?? null,
            'shipment_id' => $validated['shipment_id'] ?? null,
        ], fn ($value) => $value !== null) + $before;

        if ($dryRun) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        if (isset($validated['shipment_id'])) {
            $shipment->shipment_id = $validated['shipment_id'];
        }

        if (isset($validated['rate_id'])) {
            $shipment->rate_id = $validated['rate_id'];
        }

        $shipment->save();

        if ($shipment->order) {
            $shipment->order->shipping_option = $validated['shipping_option'];
            $shipment->order->save();
        }

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => $this->shipmentSummary($shipment->fresh('order')),
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function createTransaction(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'shipment', $id)) {
            return $denied;
        }

        $request->validate([
            'dry_run' => ['nullable', 'boolean'],
            'confirm_financial_action' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'shipment', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $shipment = Shipment::query()->with('order')->find($id);

        if (! $shipment) {
            return $this->reject($request, 'shipment', $id, 'shipment_not_found', sprintf('No shipment with id %d.', $id), 404, [], $key);
        }

        $dryRun = $this->isDryRun($request);
        $before = $this->shipmentSummary($shipment);

        if ($dryRun) {
            $this->auditSuccess($request, 'shipment', $id, $key, true, $before, [
                'would_buy_label_for_rate_id' => $shipment->rate_id,
            ]);

            return $this->writeResponse(true, $before, [
                'would_buy_label_for_rate_id' => $shipment->rate_id,
                'estimated_cost_note' => 'Shippo charges the account attached to the configured key when the label is bought.',
            ]);
        }

        if (! $request->boolean('confirm_financial_action', false)) {
            return $this->reject(
                $request,
                'shipment',
                $id,
                'financial_confirmation_required',
                'Buying a shipping label spends money. Resend with confirm_financial_action=true after a human approved the purchase.',
                422,
                ['required_field' => 'confirm_financial_action'],
                $key
            );
        }

        if (! $shipment->rate_id) {
            return $this->reject($request, 'shipment', $id, 'rate_not_selected', 'The shipment has no Shippo rate selected; call the rates action and set a rate first.', 422, [], $key);
        }

        $transaction = $this->shippo->createTransaction((string) $shipment->rate_id);

        if (Arr::get($transaction, 'status') !== 'SUCCESS') {
            $messages = collect((array) Arr::get($transaction, 'messages', []))->pluck('text')->implode('; ');

            return $this->reject($request, 'shipment', $id, 'shippo_transaction_failed', $messages !== '' ? $messages : 'Shippo did not return a successful transaction.', 502, ['id' => $id], $key);
        }

        $shipment->tracking_link = Arr::get($transaction, 'tracking_url_provider');
        $shipment->label_url = Arr::get($transaction, 'label_url');
        $shipment->tracking_id = Arr::get($transaction, 'object_id');
        $shipment->metadata = json_encode($transaction);
        $shipment->save();

        ShipmentHistory::query()->create([
            'action' => 'create_transaction',
            'description' => sprintf('Shippo label bought, tracking %s.', (string) Arr::get($transaction, 'tracking_number')),
            'order_id' => $shipment->order_id,
            'user_id' => $request->user()?->getAuthIdentifier(),
            'shipment_id' => $shipment->id,
        ]);

        $after = $this->shipmentSummary($shipment->fresh('order'));

        $this->auditSuccess($request, 'shipment', $id, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => [
                'transaction' => $transaction,
                'tracking_number' => Arr::get($transaction, 'tracking_number'),
                'label_url' => Arr::get($transaction, 'label_url'),
            ],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateSettings(Request $request, SettingStore $settingStore): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'shippo_settings')) {
            return $denied;
        }

        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $key = $this->idempotencyKeyOrFail($request, 'shippo_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $requested = $validated['settings'];
        $secrets = array_values(array_intersect(array_keys($requested), self::SECRET_SETTINGS));

        if ($secrets !== []) {
            return $this->reject(
                $request,
                'shippo_settings',
                null,
                'secret_setting_not_exposable',
                sprintf('These settings hold API credentials and are not writable through the MCP: %s.', implode(', ', $secrets)),
                422,
                ['rejected_keys' => $secrets],
                $key
            );
        }

        $writable = $this->filterSettings($requested, 'shipping_');
        $ignored = array_values(array_diff(array_keys($requested), array_keys($writable)));

        $before = [];
        foreach (array_keys($writable) as $settingKey) {
            $before[$settingKey] = setting($settingKey);
        }

        $dryRun = $this->isDryRun($request);

        if ($dryRun) {
            $this->auditSuccess($request, 'shippo_settings', null, $key, true, $before, $writable);

            return $this->writeResponse(true, $before, $writable, ['ignored_keys' => $ignored]);
        }

        foreach ($writable as $settingKey => $settingValue) {
            $settingStore->set($settingKey, $settingValue);
        }

        $settingStore->save();

        Cache::make(HandleShippingFeeService::class)->flush();

        $after = [];
        foreach (array_keys($writable) as $settingKey) {
            $after[$settingKey] = setting($settingKey);
        }

        $this->auditSuccess($request, 'shippo_settings', null, $key, false, $before, $after);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $after,
            'data' => ['written_keys' => array_keys($writable), 'ignored_keys' => $ignored],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function viewLog(Request $request, string $file): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'shippo_log')) {
            return $denied;
        }

        $name = basename($file);

        if ($name !== $file || ! str_ends_with($name, '.log')) {
            return $this->errorResponse('invalid_log_file', 'Only a Shippo log file name from the logs folder is accepted.', 422, ['file' => $name]);
        }

        $path = storage_path('logs/'.'shippo'.DIRECTORY_SEPARATOR.$name);

        if (! File::exists($path)) {
            $path = storage_path('logs/'.$name);
        }

        if (! File::exists($path)) {
            return $this->errorResponse('log_not_found', sprintf('No log file named %s.', $name), 404, ['file' => $name]);
        }

        $content = (string) File::get($path);

        return $this->ok([
            'file' => $name,
            'bytes' => strlen($content),
            'truncated' => strlen($content) > 200000,
            'content' => substr($content, -200000),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function shipmentSummary(Shipment $shipment): array
    {
        return [
            'id' => $shipment->getKey(),
            'order_id' => $shipment->order_id,
            'order_code' => $shipment->order?->code,
            'shipping_option' => $shipment->order?->shipping_option,
            'shipment_id' => $shipment->shipment_id,
            'rate_id' => $shipment->rate_id,
            'tracking_id' => $shipment->tracking_id,
            'tracking_link' => $shipment->tracking_link,
            'label_url' => $shipment->label_url,
            'status' => $shipment->status?->getValue(),
        ];
    }
}
