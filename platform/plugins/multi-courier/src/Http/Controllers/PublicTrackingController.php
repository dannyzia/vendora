<?php

namespace Ashikul\MultiCourier\Http\Controllers;

use Ashikul\MultiCourier\Models\Shipment;
use Botble\Ecommerce\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;

class PublicTrackingController extends Controller
{
    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $reference = trim($data['order']);
        $email = strtolower(trim($data['email']));
        $digits = preg_replace('/\D+/', '', $reference);

        $query = Order::query()->with(['shippingAddress', 'user']);
        $query->where(function ($builder) use ($reference, $digits): void {
            if (Schema::hasColumn((new Order())->getTable(), 'code')) {
                $builder->where('code', $reference)
                    ->orWhere('code', ltrim($reference, '#'));
            }
            if ($digits !== '') {
                $builder->orWhere('id', (int) $digits);
                if ((int) $digits > 10000000) {
                    $builder->orWhere('id', (int) $digits - 10000000);
                }
            }
        });

        $order = $query->latest('id')->first();
        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Order not found.'], 404);
        }

        $emails = collect([
            data_get($order, 'user.email'),
            data_get($order, 'shippingAddress.email'),
            data_get($order, 'billingAddress.email'),
            data_get($order, 'email'),
        ])->filter()->map(fn ($value) => strtolower(trim((string) $value)))->unique();

        if (! $emails->contains($email)) {
            return response()->json(['success' => false, 'message' => 'Order email does not match.'], 422);
        }

        $shipments = Shipment::query()
            ->where('order_id', $order->getKey())
            ->whereNotNull('consignment_id')
            ->latest('sent_at')
            ->get()
            ->map(function (Shipment $shipment): array {
                $trackingCode = $shipment->tracking_code ?: $shipment->consignment_id;
                $trackingUrl = trim((string) $shipment->tracking_url);

                if ($trackingUrl === '') {
                    $response = is_array($shipment->response_payload) ? $shipment->response_payload : [];
                    foreach (['consignment.tracking_url', 'data.tracking_url', 'tracking_url', 'data.tracking_link', 'tracking_link', 'data.url'] as $key) {
                        $candidate = trim((string) data_get($response, $key));
                        if ($candidate !== '') {
                            $trackingUrl = $candidate;
                            break;
                        }
                    }
                }

                if ($trackingUrl === '') {
                    $pattern = trim((string) setting('multi_courier_' . $shipment->courier . '_tracking_url_pattern', ''));
                    if ($pattern !== '') {
                        $trackingUrl = str_replace(
                            ['{tracking_code}', '{consignment_id}', '{id}'],
                            [rawurlencode((string) $trackingCode), rawurlencode((string) $shipment->consignment_id), rawurlencode((string) $shipment->consignment_id)],
                            $pattern
                        );
                    }
                }

                if ($trackingUrl !== '' && ! preg_match('~^https?://~i', $trackingUrl)) {
                    $trackingUrl = '';
                }

                return [
                    'courier' => ucfirst($shipment->courier),
                    'courier_key' => $shipment->courier,
                    'consignment_id' => $shipment->consignment_id,
                    'tracking_code' => $trackingCode,
                    'tracking_url' => $trackingUrl ?: null,
                    'status' => $shipment->status,
                    'sent_at' => optional($shipment->sent_at)->toIso8601String(),
                    'last_synced_at' => optional($shipment->last_synced_at)->toIso8601String(),
                ];
            })->values();

        return response()->json([
            'success' => true,
            'order_id' => $order->getKey(),
            'shipments' => $shipments,
        ]);
    }
}
