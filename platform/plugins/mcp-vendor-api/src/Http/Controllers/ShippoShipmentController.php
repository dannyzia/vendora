<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Shipment;
use Botble\Ecommerce\Models\ShipmentHistory;
use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UpdateShippoRateRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The vendor dashboard's Shippo order panel, as tools.
 *
 * The panel renders four screens with HTML fragments against a Shippo shipment:
 * `show` (the quoted rate and the parcel), `rates` (re-quote and list the other
 * rates), `createTransaction` (buy the label of the selected rate) and
 * `updateRate` (move the shipment onto another rate). The JSON below carries the
 * same data, and the two writes keep the panel's side effects: the shipment row,
 * the order's shipping option and a shipment history row per change.
 *
 * The panel's own `Shippo` service is used for every Shippo call, so nothing is
 * reimplemented here. Label purchase spends the store balance at Shippo and cannot
 * be undone, so it needs confirm_purchase=true; the panel has no such guard.
 */
class ShippoShipmentController extends Controller
{
    use HandlesVendorWrite;

    /**
     * The shipping method value the Shippo panel is registered for.
     */
    protected const SHIPPO_SHIPPING_METHOD = 'shippo';

    /**
     * A shipment in one of these states can no longer buy a label, exactly like
     * Shippo::canCreateTransaction() in the panel.
     *
     * @var array<int, string>
     */
    protected const LABEL_REFUSED_SHIPMENT_STATUSES = ['canceled', 'delivering', 'delivered', 'not_delivered'];

    public function show(Request $request, int $id): JsonResponse
    {
        $context = $this->context($request, $id);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        [$shippo, $order, $shipment] = $context;

        $shipmentShippo = $this->retrieve($shippo, $shipment);

        if ($shipmentShippo instanceof JsonResponse) {
            return $shipmentShippo;
        }

        // The panel rewrites a cash-on-delivery amount that no longer matches the
        // order, re-quotes the shipment and moves the shipment onto the rate of the
        // order's shipping option. Mirror it only for a real COD order.
        $codAmount = (float) Arr::get($shipmentShippo, 'extra.COD.amount', 0);

        if ($codAmount > 0 && $this->isCashOnDelivery($order) && $codAmount != (float) $order->amount) {
            Arr::set($shipmentShippo, 'extra.COD.amount', (float) $order->amount);

            $requoted = $this->refresh($shippo, $shipmentShippo, $order);

            if (! $requoted instanceof JsonResponse) {
                $shipmentShippo = $requoted;

                $rate = $this->rateForOption($shipmentShippo, (string) $order->getRawOriginal('shipping_option'));

                if ($rate) {
                    $shipment->shipment_id = (string) Arr::get($shipmentShippo, 'object_id');
                    $shipment->rate_id = (string) Arr::get($rate, 'object_id');
                    $shipment->save();
                }
            }
        }

        return $this->dataResponse([
            'order' => $this->orderSummary($order),
            'shippo_shipment_id' => (string) Arr::get($shipmentShippo, 'object_id', $shipment->shipment_id),
            'rate' => $this->selectedRate($shipmentShippo, $shipment, $order),
            'parcel' => $this->parcelSummary($shipmentShippo),
            'cod' => $this->codSummary($shipmentShippo, $order),
            'can_purchase_label' => $this->canPurchaseLabel($order, $shipment),
        ]);
    }

    /**
     * Re-quote the shipment and list the rates other than the selected one, the
     * panel's "view other exchange rates" accordion sorted by price.
     */
    public function rates(Request $request, int $id): JsonResponse
    {
        $context = $this->context($request, $id);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        [$shippo, $order, $shipment] = $context;

        $shipmentShippo = $this->retrieve($shippo, $shipment);

        if ($shipmentShippo instanceof JsonResponse) {
            return $shipmentShippo;
        }

        $requoted = $this->refresh($shippo, $shipmentShippo, $order);

        if ($requoted instanceof JsonResponse) {
            return $requoted;
        }

        try {
            $rates = $shippo->sortRates(Arr::get($requoted, 'rates', []));
        } catch (Throwable $exception) {
            return $this->errorResponse('shippo_rates_failed', $exception->getMessage(), 502);
        }

        $selected = $this->rateForOption($requoted, (string) $order->getRawOriginal('shipping_option'));
        $selectedToken = $selected ? (string) Arr::get($selected, 'servicelevel.token') : null;

        $others = array_values(array_filter(
            $rates,
            static fn ($rate): bool => (string) Arr::get($rate, 'servicelevel.token') !== $selectedToken
        ));

        return $this->dataResponse([
            'order' => $this->orderSummary($order),
            'shippo_shipment_id' => (string) Arr::get($requoted, 'object_id', $shipment->shipment_id),
            'selected' => $selected ? $this->rateSummary($selected) : null,
            'rates' => array_map(fn ($rate): array => $this->rateSummary($rate), $others),
        ]);
    }

    /**
     * Buy the label of the rate the shipment is on, the panel's "ready to be
     * shipped out" button. It spends the store balance at Shippo and cannot be
     * undone, so the caller has to confirm the purchase explicitly.
     */
    public function createTransaction(Request $request, int $id): JsonResponse
    {
        $context = $this->context($request, $id);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        [$shippo, $order, $shipment] = $context;

        if (! $this->isTrue($request->input('confirm_purchase'))) {
            return $this->errorResponse(
                'purchase_not_confirmed',
                'Buying a shipping label spends the store balance at Shippo and cannot be undone. Resend with confirm_purchase=true after a human approved the purchase.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        if (! $this->canPurchaseLabel($order, $shipment)) {
            return $this->errorResponse(
                'transaction_not_allowed',
                'This order cannot buy a label: it is canceled, the shipment is already on its way, or the order is not a Shippo order.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        try {
            $transaction = $shippo->createTransaction((string) $shipment->rate_id);
        } catch (Throwable $exception) {
            return $this->errorResponse('transaction_failed', $exception->getMessage(), 502);
        }

        if (! is_array($transaction) || Arr::get($transaction, 'status') !== 'SUCCESS') {
            return $this->errorResponse(
                'transaction_failed',
                $this->transactionMessage($transaction),
                502,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $actor = (int) VendorContext::vendor($request)->getKey();

        try {
            DB::transaction(function () use ($shipment, $transaction, $actor): void {
                $shipment->tracking_link = (string) Arr::get($transaction, 'tracking_url_provider');
                $shipment->label_url = (string) Arr::get($transaction, 'label_url');
                $shipment->tracking_id = (string) Arr::get($transaction, 'object_id');
                $shipment->metadata = json_encode($transaction);
                $shipment->status = 'ready_to_be_shipped_out';
                $shipment->save();

                $this->history(
                    $shipment,
                    'create_transaction',
                    sprintf('Shippo label bought for tracking number %s.', (string) Arr::get($transaction, 'tracking_number')),
                    $actor
                );

                $this->history(
                    $shipment,
                    'update_status',
                    'Shipping status changed to ready to be shipped out.',
                    $actor
                );
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('transaction_not_recorded', 'The label was bought but not recorded: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse([
            'order' => $this->orderSummary($order->refresh()),
            'shipment' => $this->shipmentSummary($shipment->refresh()),
            'label_url' => $shipment->label_url,
            'tracking_id' => $shipment->tracking_id,
            'tracking_link' => $shipment->tracking_link,
        ]);
    }

    /**
     * Move the order and its shipment onto another rate of the re-quoted Shippo
     * shipment. The panel does this from the "update rate" button; the order's
     * shipping option and total follow the new rate.
     */
    public function updateRate(UpdateShippoRateRequest $request, int $id): JsonResponse
    {
        $context = $this->context($request, $id);

        if ($context instanceof JsonResponse) {
            return $context;
        }

        [$shippo, $order, $shipment] = $context;

        $shipmentShippo = $this->retrieve($shippo, $shipment);

        if ($shipmentShippo instanceof JsonResponse) {
            return $shipmentShippo;
        }

        $requoted = $this->refresh($shippo, $shipmentShippo, $order);

        if ($requoted instanceof JsonResponse) {
            return $requoted;
        }

        $shippingOption = (string) $request->validated()['shipping_option'];

        $rate = $this->rateForOption($requoted, $shippingOption)
            ?? $this->rateForOption($shipmentShippo, $shippingOption);

        if (! $rate) {
            return $this->errorResponse(
                'rate_not_found',
                sprintf('Shippo returned no rate with the service token %s.', $shippingOption),
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $actor = (int) VendorContext::vendor($request)->getKey();

        try {
            DB::transaction(function () use ($order, $shipment, $requoted, $rate, $shippingOption, $actor): void {
                $order->shipping_option = $shippingOption;
                $order->save();

                $shipment->shipment_id = (string) Arr::get($requoted, 'object_id', $shipment->shipment_id);
                $shipment->rate_id = (string) Arr::get($rate, 'object_id');
                $shipment->save();

                $this->history(
                    $shipment,
                    'update_rate',
                    sprintf('Shipping rate changed to %s.', $this->rateServiceName($rate)),
                    $actor
                );
            });
        } catch (Throwable $exception) {
            return $this->errorResponse('rate_not_saved', 'The rate could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse([
            'order' => $this->orderSummary($order->refresh()),
            'shipment' => $this->shipmentSummary($shipment->refresh()),
            'rate' => $this->rateSummary($rate),
        ]);
    }

    /**
     * Resolve the store's order, its Shippo shipment and the Shippo service, or
     * the error response to return instead.
     *
     * @return array{0: object, 1: Order, 2: Shipment}|JsonResponse
     */
    protected function context(Request $request, int $id): array|JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d for your store.', $id), 404);
        }

        if ((string) $order->getRawOriginal('shipping_method') !== self::SHIPPO_SHIPPING_METHOD) {
            return $this->errorResponse(
                'not_a_shippo_order',
                'This order was not placed with a Shippo shipping method, so it has no Shippo panel.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $shipment = Shipment::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('id')
            ->first();

        if (! $shipment || ! $shipment->shipment_id) {
            return $this->errorResponse(
                'shippo_shipment_not_found',
                'This order has no quoted Shippo shipment yet, so there is no rate to show.',
                404,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $shippo = $this->shippo();

        if (! $shippo) {
            return $this->errorResponse(
                'shippo_unavailable',
                'The Shippo plugin is not active, so its order panel is unavailable.',
                409,
                ['order_id' => (int) $order->getKey()]
            );
        }

        return [$shippo, $order, $shipment];
    }

    /**
     * The panel's Shippo service, or null when the plugin is not installed and
     * active (its class is only autoloadable while it is).
     */
    protected function shippo(): ?object
    {
        $class = 'Botble\Shippo\Shippo';

        if (! class_exists($class)) {
            return null;
        }

        return app($class);
    }

    /**
     * The panel's ShippoController::refreshShipment(): re-quote the shipment from
     * the addresses and parcel Shippo already stored for it.
     *
     * @param  array<string, mixed>  $shipmentShippo
     * @return array<string, mixed>|JsonResponse
     */
    protected function refresh(object $shippo, array $shipmentShippo, Order $order): array|JsonResponse
    {
        if (! Arr::has($shipmentShippo, 'extra.reference_2')) {
            Arr::set($shipmentShippo, 'extra.reference_2', $order->code);
        }

        $params = [
            'address_from' => Arr::get($shipmentShippo, 'address_from.object_id'),
            'address_to' => Arr::get($shipmentShippo, 'address_to.object_id'),
            'extra' => Arr::get($shipmentShippo, 'extra'),
            'parcels' => [Arr::get($shipmentShippo, 'parcels.0.object_id')],
        ];

        if (Arr::has($shipmentShippo, 'customs_declaration')) {
            $params['customs_declaration'] = Arr::get($shipmentShippo, 'customs_declaration');
        }

        if (Arr::has($shipmentShippo, 'metadata')) {
            $params['metadata'] = Arr::get($shipmentShippo, 'metadata');
        }

        try {
            $requoted = $shippo->createShipment($params);
        } catch (Throwable $exception) {
            return $this->errorResponse('shippo_requote_failed', $exception->getMessage(), 502);
        }

        if (! is_array($requoted) || ! $this->succeeded($requoted)) {
            return $this->errorResponse(
                'shippo_requote_failed',
                $this->transactionMessage($requoted),
                502,
                ['order_id' => (int) $order->getKey()]
            );
        }

        return $requoted;
    }

    /**
     * Retrieve the Shippo shipment of a shipment row, or the error to return.
     *
     * @return array<string, mixed>|JsonResponse
     */
    protected function retrieve(object $shippo, Shipment $shipment): array|JsonResponse
    {
        try {
            $shipmentShippo = $shippo->retrieveShipment((string) $shipment->shipment_id);
        } catch (Throwable $exception) {
            return $this->errorResponse('shippo_shipment_failed', $exception->getMessage(), 502);
        }

        if (! is_array($shipmentShippo) || ! $this->succeeded($shipmentShippo)) {
            return $this->errorResponse(
                'shippo_shipment_failed',
                $this->transactionMessage($shipmentShippo),
                502,
                ['order_id' => (int) $shipment->order_id]
            );
        }

        return $shipmentShippo;
    }

    /**
     * The panel's Shippo::canCreateTransaction(), read from the raw columns so the
     * check never depends on the Shippo plugin having registered its enum value.
     */
    protected function canPurchaseLabel(Order $order, Shipment $shipment): bool
    {
        return (string) $order->getRawOriginal('shipping_method') === self::SHIPPO_SHIPPING_METHOD
            && (string) $order->getRawOriginal('status') !== 'canceled'
            && ! in_array((string) $shipment->getRawOriginal('status'), self::LABEL_REFUSED_SHIPMENT_STATUSES, true)
            && $shipment->rate_id;
    }

    /**
     * The order's payment channel, read straight from the payment row: the
     * Order::payment() relation is empty unless the payment plugin is active, so
     * it would silently hide a cash-on-delivery order here.
     */
    protected function isCashOnDelivery(Order $order): bool
    {
        $channel = DB::table('payments')
            ->where('order_id', $order->getKey())
            ->orderByDesc('id')
            ->value('payment_channel');

        return (string) $channel === 'cod';
    }

    /**
     * @param  array<string, mixed>|mixed  $response
     */
    protected function succeeded(mixed $response): bool
    {
        return is_array($response) && Arr::get($response, 'status') === 'SUCCESS';
    }

    /**
     * The message Shippo returns for a failed object, or a generic one.
     */
    protected function transactionMessage(mixed $response): string
    {
        if (! is_array($response)) {
            return 'Shippo returned no usable response.';
        }

        $messages = Arr::get($response, 'messages', []);

        if (is_array($messages) && $messages !== []) {
            $texts = array_filter(array_map(
                static fn ($message): string => (string) Arr::get($message, 'text', ''),
                $messages
            ));

            if ($texts !== []) {
                return implode('; ', $texts);
            }
        }

        return (string) (Arr::get($response, 'message') ?: 'Shippo returned no usable response.');
    }

    /**
     * @param  array<string, mixed>  $shipmentShippo
     * @return array<string, mixed>|null
     */
    protected function rateForOption(array $shipmentShippo, string $shippingOption): ?array
    {
        if ($shippingOption === '') {
            return null;
        }

        $rate = Arr::first(
            Arr::get($shipmentShippo, 'rates', []),
            static fn ($rate): bool => (string) Arr::get($rate, 'servicelevel.token') === $shippingOption
        );

        return is_array($rate) ? $rate : null;
    }

    /**
     * The rate the panel shows: the shipment's own rate, else the rate of the
     * order's shipping option.
     *
     * @param  array<string, mixed>  $shipmentShippo
     * @return array<string, mixed>|null
     */
    protected function selectedRate(array $shipmentShippo, Shipment $shipment, Order $order): ?array
    {
        $rate = Arr::first(
            Arr::get($shipmentShippo, 'rates', []),
            static fn ($rate): bool => (string) Arr::get($rate, 'object_id') === (string) $shipment->rate_id
        );

        if (is_array($rate)) {
            return $this->rateSummary($rate);
        }

        $byOption = $this->rateForOption($shipmentShippo, (string) $order->getRawOriginal('shipping_option'));

        return $byOption ? $this->rateSummary($byOption) : null;
    }

    /**
     * @param  array<string, mixed>  $rate
     * @return array<string, mixed>
     */
    protected function rateSummary(array $rate): array
    {
        return [
            'id' => (string) Arr::get($rate, 'object_id'),
            'service_token' => (string) Arr::get($rate, 'servicelevel.token'),
            'service_name' => (string) Arr::get($rate, 'servicelevel.name'),
            'provider' => (string) Arr::get($rate, 'provider'),
            'amount' => (float) Arr::get($rate, 'amount_local'),
            'currency' => (string) Arr::get($rate, 'currency_local'),
            'estimated_days' => (int) (Arr::get($rate, 'estimated_days') ?: Arr::get($rate, 'days', 0)),
            'image' => (string) Arr::get($rate, 'provider_image_75'),
        ];
    }

    /**
     * @param  array<string, mixed>  $rate
     */
    protected function rateServiceName(array $rate): string
    {
        return (string) (Arr::get($rate, 'servicelevel.name') ?: Arr::get($rate, 'servicelevel.token'));
    }

    /**
     * @param  array<string, mixed>  $shipmentShippo
     * @return array<string, mixed>
     */
    protected function parcelSummary(array $shipmentShippo): array
    {
        $parcel = Arr::get($shipmentShippo, 'parcels.0', []);

        return [
            'weight' => (float) Arr::get($parcel, 'weight'),
            'mass_unit' => (string) Arr::get($parcel, 'mass_unit'),
            'length' => (float) Arr::get($parcel, 'length'),
            'width' => (float) Arr::get($parcel, 'width'),
            'height' => (float) Arr::get($parcel, 'height'),
            'distance_unit' => (string) Arr::get($parcel, 'distance_unit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $shipmentShippo
     * @return array<string, mixed>|null
     */
    protected function codSummary(array $shipmentShippo, Order $order): ?array
    {
        $cod = Arr::get($shipmentShippo, 'extra.COD');

        if (! is_array($cod) || $cod === []) {
            return null;
        }

        return [
            'amount' => (float) Arr::get($cod, 'amount'),
            'currency' => (string) Arr::get($cod, 'currency'),
            'order_amount' => (float) $order->amount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function orderSummary(Order $order): array
    {
        return [
            'id' => (int) $order->getKey(),
            'code' => (string) $order->code,
            'amount' => (float) $order->amount,
            'status' => (string) $order->getRawOriginal('status'),
            'shipping_method' => (string) $order->getRawOriginal('shipping_method'),
            'shipping_option' => (string) $order->getRawOriginal('shipping_option'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shipmentSummary(Shipment $shipment): array
    {
        return [
            'id' => (int) $shipment->getKey(),
            'order_id' => (int) $shipment->order_id,
            'shippo_shipment_id' => (string) $shipment->shipment_id,
            'rate_id' => (string) $shipment->rate_id,
            'status' => (string) $shipment->getRawOriginal('status'),
            'tracking_id' => $shipment->tracking_id,
            'tracking_link' => $shipment->tracking_link,
            'label_url' => $shipment->label_url,
        ];
    }

    protected function history(Shipment $shipment, string $action, string $description, int $actor): void
    {
        ShipmentHistory::query()->create([
            'action' => $action,
            'description' => $description,
            'shipment_id' => $shipment->getKey(),
            'order_id' => $shipment->order_id,
            'user_id' => $actor,
            'user_type' => Vendor::class,
        ]);
    }

    /**
     * Accept the true spellings a JSON body or a query string can carry.
     */
    protected function isTrue(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
    }
}
