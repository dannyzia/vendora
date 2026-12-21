<?php

namespace Ashikul\MultiCourier\Http\Controllers;

use Ashikul\MultiCourier\Models\Shipment;
use Ashikul\MultiCourier\Support\Config;
use Ashikul\MultiCourier\Services\CourierManager;
use Ashikul\MultiCourier\Services\FraudService;
use Ashikul\MultiCourier\Services\LicenseService;
use Ashikul\MultiCourier\Services\AutoSyncService;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Ecommerce\Models\Order;
use Illuminate\Http\Request;

class CourierController extends BaseController
{
    public function clientConfig()
    {
        $couriers = [];
        foreach (['steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'carrybee' => 'Carrybee', 'paperfly' => 'Paperfly', 'redx' => 'RedX'] as $id => $label) {
            if (Config::enabled($id)) $couriers[] = ['id' => $id, 'label' => $label];
        }

        return response()->json([
            'couriers' => $couriers,
            'sendUrl' => route('multi-courier.send'),
            'bulkSendUrl' => route('multi-courier.bulk-send'),
            'orderSidebarUrl' => route('multi-courier.order-sidebar', ['reference' => '__ORDER__']),
            'ordersPath' => '/' . trim(\Botble\Base\Facades\BaseHelper::getAdminPrefix(), '/') . '/ecommerce/orders',
            'licenseActive' => app(LicenseService::class)->isActive(),
            'trial' => [
                'sendRemaining' => app(LicenseService::class)->remainingCourierSends(),
                'fraudRemaining' => app(LicenseService::class)->remainingFraudChecks(),
                'licenseUrl' => route('multi-courier.license'),
            ],
        ]);
    }

    public function send(Request $request, CourierManager $manager, LicenseService $license)
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'courier' => ['required', 'in:steadfast,pathao,carrybee,paperfly,redx'],
            'name' => ['nullable', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
            'cod_amount' => ['nullable', 'numeric', 'min:0'],
            'weight' => ['nullable', 'numeric', 'min:0.001', 'max:200'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! Config::enabled($data['courier'])) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage(ucfirst($data['courier']) . ' is disabled.');
        }

        $authorization = $license->authorizeFeature('courier');
        if (! ($authorization['success'] ?? false)) {
            $code = ($authorization['status'] ?? '') === 'locked' ? 423 : (($authorization['network_error'] ?? false) ? 503 : 402);
            return $this->httpResponse()->setError()->setCode($code)->setMessage((string) ($authorization['message'] ?? $license->trialMessage('send')));
        }

        try {
            $shipment = $manager->send(Order::query()->findOrFail($data['order_id']), $data['courier'], $data);

            return $this->httpResponse()->setData($shipment)->setMessage('Order sent to ' . ucfirst($data['courier']) . ' successfully.');
        } catch (\Throwable $e) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage($e->getMessage());
        }
    }

    public function bulkSend(Request $request, CourierManager $manager, LicenseService $license)
    {
        $data = $request->validate([
            'order_ids' => ['required', 'array', 'min:1', 'max:100'],
            'order_ids.*' => ['required', 'integer', 'distinct'],
            'courier' => ['required', 'in:steadfast,pathao,carrybee,paperfly,redx'],
        ]);

        if (! Config::enabled($data['courier'])) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage(ucfirst($data['courier']) . ' is disabled or not configured.');
        }

        $orders = Order::query()->whereIn('id', $data['order_ids'])->get()->keyBy('id');
        $success = [];
        $failed = [];

        foreach ($data['order_ids'] as $orderId) {
            $order = $orders->get($orderId);
            if (! $order) {
                $failed[] = ['order_id' => $orderId, 'message' => 'Order not found.'];
                continue;
            }

            $authorization = $license->authorizeFeature('courier');
            if (! ($authorization['success'] ?? false)) {
                $failed[] = ['order_id' => $orderId, 'message' => (string) ($authorization['message'] ?? $license->trialMessage('send'))];
                if (($authorization['status'] ?? '') === 'locked' || ($authorization['status'] ?? '') === 'trial_exhausted') {
                    break;
                }
                continue;
            }

            try {
                $shipment = $manager->send($order, $data['courier']);
                $success[] = ['order_id' => $orderId, 'consignment_id' => $shipment->consignment_id];
            } catch (\Throwable $e) {
                $failed[] = ['order_id' => $orderId, 'message' => $e->getMessage()];
            }
        }

        $message = count($success) . ' order(s) sent successfully';
        if ($failed) {
            $message .= '; ' . count($failed) . ' failed.';
        } else {
            $message .= '.';
        }

        return $this->httpResponse()->setData([
            'success' => $success,
            'failed' => $failed,
            'trial_remaining' => $license->remainingCourierSends(),
        ])->setMessage($message);
    }

    public function sync(int $shipment, CourierManager $manager)
    {
        try {
            $shipment = $manager->sync(Shipment::findOrFail($shipment));

            return $this->httpResponse()->setData($shipment)->setMessage('Courier status updated.');
        } catch (\Throwable $e) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage($e->getMessage());
        }
    }


    public function syncAll(AutoSyncService $autoSync)
    {
        try {
            $result = $autoSync->runIfDue(true);

            return $this->httpResponse()->setData($result)->setMessage(
                sprintf(
                    'Courier sync completed: %d checked, %d changed, %d failed.',
                    (int) ($result['processed'] ?? 0),
                    (int) ($result['updated'] ?? 0),
                    (int) ($result['failed'] ?? 0)
                )
            );
        } catch (\Throwable $e) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage($e->getMessage());
        }
    }

    public function fraud(Request $request, FraudService $service, LicenseService $license)
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'order_id' => ['nullable', 'integer']]);

        if (! Config::enabled('fraud')) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage('BD Courier fraud check is disabled.');
        }

        $authorization = $license->authorizeFeature('fraud');
        if (! ($authorization['success'] ?? false)) {
            $code = ($authorization['status'] ?? '') === 'locked' ? 423 : (($authorization['network_error'] ?? false) ? 503 : 402);
            return $this->httpResponse()->setError()->setCode($code)->setMessage((string) ($authorization['message'] ?? $license->trialMessage('fraud')));
        }

        try {
            $check = $service->check($data['phone'], $data['order_id'] ?? null);

            return $this->httpResponse()->setData($check)->setMessage('Fraud check completed.');
        } catch (\Throwable $e) {
            return $this->httpResponse()->setError()->setCode(422)->setMessage($e->getMessage());
        }
    }
}
