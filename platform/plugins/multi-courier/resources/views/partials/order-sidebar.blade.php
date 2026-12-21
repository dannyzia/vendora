@php
    $mcShipment = \Ashikul\MultiCourier\Models\Shipment::where('order_id', $order->getKey())->latest()->first();
    $mcFraud = \Ashikul\MultiCourier\Models\FraudCheck::where('order_id', $order->getKey())->latest()->first();
    $mcAddress = $order->shippingAddress;
    $mcCustomer = $mcAddress->name ?: optional($order->user)->name ?: 'Customer';
    $mcEmail = $mcAddress->email ?: optional($order->user)->email;
    $mcPhone = $mcAddress->phone ?: optional($order->user)->phone;
    $mcPathao = (bool) setting('multi_courier_pathao_enabled', false);
    $mcSteadfast = (bool) setting('multi_courier_steadfast_enabled', false);
    $mcFraudEnabled = (bool) setting('multi_courier_fraud_enabled', false);
    $mcRows = is_array(optional($mcFraud)->breakdown) ? $mcFraud->breakdown : [];
    $risk = strtolower((string) optional($mcFraud)->risk);
    $riskClass = match ($risk) {
        'high', 'danger', 'risky' => 'bg-danger text-white',
        'medium', 'warning', 'moderate' => 'bg-warning text-dark',
        'low', 'safe' => 'bg-success text-white',
        'new' => 'bg-info text-white',
        default => 'bg-secondary text-white',
    };
@endphp

<div class="card mt-3" id="multi-courier-order-sidebar-v202">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h4 class="card-title mb-0">BD Courier Fraud Check</h4>
        @if($mcFraud)
            <span class="badge {{ $riskClass }}">{{ ucfirst($risk ?: 'Unknown') }}</span>
        @endif
    </div>

    <div class="card-body">
        <div class="mb-3 small">
            <div><strong>Name:</strong> {{ $mcCustomer }}</div>
            @if($mcEmail)<div><strong>Email:</strong> {{ $mcEmail }}</div>@endif
            <div><strong>Phone:</strong> {{ $mcPhone ?: 'Not available' }}</div>
        </div>

        @if($mcFraudEnabled)
            @if($mcFraud)
                @if(count($mcRows))
                    <div class="table-responsive mb-3">
                        <table class="table table-sm table-vcenter mb-0">
                            <thead>
                                <tr>
                                    <th>Courier</th>
                                    <th class="text-center">Total</th>
                                    <th class="text-center">Success</th>
                                    <th class="text-center">Cancel</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($mcRows as $row)
                                    <tr>
                                        <td class="fw-semibold">{{ ucwords(str_replace(['_', '-'], ' ', (string) ($row['courier'] ?? 'Courier'))) }}</td>
                                        <td class="text-center">{{ (int) ($row['total'] ?? 0) }}</td>
                                        <td class="text-center text-success">{{ (int) ($row['success'] ?? 0) }}</td>
                                        <td class="text-center text-danger">{{ (int) ($row['cancel'] ?? 0) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="alert alert-info py-2">API returned an overall result, but no courier-wise breakdown was included.</div>
                @endif

                <div class="border rounded p-3 mb-3">
                    <div class="d-flex justify-content-between mb-1"><span>Total parcels</span><strong>{{ $mcFraud->total }}</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Successful</span><strong class="text-success">{{ $mcFraud->success }}</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Cancelled</span><strong class="text-danger">{{ $mcFraud->cancel }}</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Success rate</span><strong>{{ number_format((float) $mcFraud->success_rate, 1) }}%</strong></div>
                    <div class="d-flex justify-content-between"><span>Risk level</span><span class="badge {{ $riskClass }}">{{ ucfirst($risk ?: 'Unknown') }}</span></div>
                </div>
                <div class="text-muted small mb-3">Last checked: {{ optional($mcFraud->created_at)->diffForHumans() }}</div>
            @else
                <div class="alert alert-secondary py-2">No real BD Courier report has been checked for this customer yet.</div>
            @endif

            <button type="button" class="btn btn-warning w-100 mc-fraud" @disabled(!$mcPhone)>
                <i class="ti ti-refresh me-1"></i>{{ $mcFraud ? 'Recheck Fraud Data' : 'Check Fraud Data' }}
            </button>
        @else
            <div class="alert alert-secondary py-2">BD Courier Fraud API is disabled in Multi Courier settings.</div>
        @endif
    </div>
</div>

<div class="card mt-3" id="multi-courier-send-card-v202">
    <div class="card-header">
        <h4 class="card-title mb-0">Send to Courier</h4>
    </div>
    <div class="card-body">
        @if($mcShipment)
            <div class="border rounded p-3 mb-3">
                <div class="d-flex justify-content-between mb-1"><span>Courier</span><strong>{{ ucfirst($mcShipment->courier) }}</strong></div>
                <div class="d-flex justify-content-between mb-1"><span>Consignment</span><strong>{{ $mcShipment->consignment_id ?: '—' }}</strong></div>
                <div class="d-flex justify-content-between"><span>Status</span><span class="badge bg-info text-white">{{ $mcShipment->status }}</span></div>
            </div>
        @endif

        <div class="d-grid gap-2">
            @if($mcSteadfast)
                <button type="button" class="btn btn-success mc-send" data-courier="steadfast">
                    <i class="ti ti-truck-delivery me-1"></i>Send to Steadfast
                </button>
            @endif
            @if($mcPathao)
                <button type="button" class="btn btn-primary mc-send" data-courier="pathao">
                    <i class="ti ti-route me-1"></i>Send to Pathao
                </button>
            @endif
            @if(!$mcPathao && !$mcSteadfast)
                <span class="text-secondary">Enable at least one courier in Multi Courier settings.</span>
            @endif
            @if($mcShipment)
                <button type="button" class="btn btn-outline-info mc-sync" data-id="{{ $mcShipment->id }}">Recheck Courier Status</button>
            @endif
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    const post = async (url, data) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
            body: JSON.stringify(data),
        });
        const json = await response.json();
        if (!response.ok || json.error) throw new Error(json.message || 'Request failed');
        return json;
    };

    document.querySelectorAll('#multi-courier-send-card-v202 .mc-send').forEach(button => {
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const result = await post('{{ route('multi-courier.send') }}', {order_id: {{ $order->getKey() }}, courier: button.dataset.courier});
                Botble.showSuccess(result.message || 'Order sent successfully');
                location.reload();
            } catch (error) {
                Botble.showError(error.message);
            } finally {
                button.disabled = false;
            }
        });
    });

    document.querySelector('#multi-courier-order-sidebar-v202 .mc-fraud')?.addEventListener('click', async event => {
        event.currentTarget.disabled = true;
        try {
            const result = await post('{{ route('multi-courier.fraud') }}', {order_id: {{ $order->getKey() }}, phone: @json($mcPhone)});
            Botble.showSuccess(result.message || 'Fraud check completed');
            location.reload();
        } catch (error) {
            Botble.showError(error.message);
            event.currentTarget.disabled = false;
        }
    });

    document.querySelector('#multi-courier-send-card-v202 .mc-sync')?.addEventListener('click', async event => {
        event.currentTarget.disabled = true;
        try {
            const result = await post('{{ route('multi-courier.sync', ['shipment' => '__SHIPMENT__']) }}'.replace('__SHIPMENT__', event.currentTarget.dataset.id), {});
            Botble.showSuccess(result.message || 'Courier status updated');
            location.reload();
        } catch (error) {
            Botble.showError(error.message);
            event.currentTarget.disabled = false;
        }
    });
});
</script>
