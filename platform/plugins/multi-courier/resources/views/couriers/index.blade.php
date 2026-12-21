@extends(BaseHelper::getAdminMasterLayoutTemplate())
@section('content')
<x-core::card>
    <x-core::card.header>
        <div class="d-flex justify-content-between align-items-center w-100 gap-3 flex-wrap">
            <div>
                <x-core::card.title>{{ ucfirst($courier) }} Courier Orders</x-core::card.title>
                <div class="text-secondary small">Select one or many orders and send them together.</div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <span class="text-secondary small">Plugin v{{ $pluginVersion }}</span>
                <span id="mc-last-sync" class="text-secondary small">Last sync: {{ $lastAutoSyncAt ? \Carbon\Carbon::createFromTimestamp($lastAutoSyncAt)->diffForHumans() : 'Never' }}</span>
                <label class="form-check form-switch mb-0 d-flex align-items-center gap-2">
                    <input class="form-check-input" type="checkbox" id="mc-auto-reload">
                    <span class="form-check-label small">Auto reload (30s)</span>
                </label>
                <button type="button" id="mc-reload-page" class="btn btn-outline-secondary btn-sm"><i class="ti ti-refresh me-1"></i>Reload</button>
                <button type="button" id="mc-sync-all" class="btn btn-outline-primary btn-sm"><i class="ti ti-cloud-download me-1"></i>Sync statuses</button>
                <span id="mc-selected-count" class="text-secondary small">0 selected</span>
                <button type="button" id="mc-bulk-send" class="btn btn-primary" disabled>Send Selected to {{ ucfirst($courier) }}</button>
                <span class="badge bg-{{ $isReady ? 'success' : 'danger' }}-lt">{{ $isReady ? 'API Ready' : 'API Not Ready' }}</span>
            </div>
        </div>
    </x-core::card.header>
    <x-core::card.body class="p-0">
        <form method="GET" class="p-3 border-bottom bg-light-subtle">
            <div class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="form-label">Search confirmed orders</label>
                    <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Order ID, customer name or phone">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Order status</label>
                    <select name="status" class="form-select">
                        <option value="">All statuses</option>
                        @foreach(['pending','processing','completed','canceled','cancelled','returned'] as $filterStatus)
                            <option value="{{ $filterStatus }}" @selected(request('status') === $filterStatus)>{{ ucfirst($filterStatus) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button class="btn btn-primary flex-fill" type="submit">Search</button>
                    <a href="{{ url()->current() }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
        </form>
        <div class="table-responsive">
            <table class="table table-vcenter card-table mb-0">
                <thead><tr><th style="width:44px"><input class="form-check-input" type="checkbox" id="mc-select-all"></th><th>Order</th><th>Customer</th><th>Phone</th><th>Amount</th><th>Order Status</th><th>Fraud Level</th><th>Courier Status</th><th>Consignment</th><th>Action</th></tr></thead>
                <tbody>
                @forelse($orders as $order)
                    @php
                        // Initialize every row variable in one Blade PHP block. This avoids
                        // scope issues seen with chained inline @php(...) directives on
                        // Laravel 13 / newer Blade compilers.
                        $shipping = $order->shippingAddress;
                        $customerPhone = \Ashikul\MultiCourier\Support\Phone::normalize((string) ($shipping?->phone ?: $order->user?->phone ?: ''));
                        $fraud = $fraudChecks->get($customerPhone);
                        $courierFraud = null;
                        if ($fraud && is_array($fraud->breakdown)) {
                            $aliases = [
                                'steadfast' => ['steadfast'],
                                'pathao' => ['pathao'],
                                'carrybee' => ['carrybee', 'carry bee'],
                                'paperfly' => ['paperfly'],
                                'redx' => ['redx', 'red x'],
                            ][$courier] ?? [$courier];
                            foreach ($fraud->breakdown as $row) {
                                $rowName = strtolower((string) ($row['courier'] ?? ''));
                                if (collect($aliases)->contains(fn ($alias) => str_contains($rowName, $alias))) {
                                    $total = (int) ($row['total'] ?? 0);
                                    $success = (int) ($row['success'] ?? 0);
                                    $cancel = (int) ($row['cancel'] ?? max(0, $total - $success));
                                    $rate = $total > 0 ? round(($success / $total) * 100, 1) : 0;
                                    $risk = $total === 0 ? 'new' : ($rate >= 90 ? 'safe' : ($rate >= 70 ? 'medium' : 'high'));
                                    $courierFraud = compact('total', 'success', 'cancel', 'rate', 'risk');
                                    break;
                                }
                            }
                        }
                    @endphp
                    <tr>
                        <td><input class="form-check-input mc-order-check" type="checkbox" value="{{ $order->id }}" @disabled((bool) optional($shipments->get($order->id))->consignment_id || !$isReady)></td>
                        <td><a href="{{ route('orders.edit', $order->id) }}">#{{ $order->code ?: $order->id }}</a></td>
                        <td>{{ $shipping?->name ?: $order->user?->name ?: 'Customer' }}</td>
                        <td>{{ $shipping?->phone ?: $order->user?->phone ?: '-' }}</td>
                        <td>{{ format_price($order->amount) }}</td>
                        <td><span class="badge bg-secondary-lt">{{ ucfirst((string) $order->status) }}</span></td>
                        <td class="mc-fraud-cell" data-phone="{{ $customerPhone }}" data-order="{{ $order->id }}">
                            @if($courierFraud)
                                @php($risk = strtolower((string) $courierFraud['risk']))
                                @php($riskClass = match($risk) { 'low', 'safe' => 'success', 'medium', 'moderate' => 'warning', 'high', 'risky', 'fraud' => 'danger', 'new' => 'info', default => 'secondary' })
                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                    <span class="badge bg-{{ $riskClass }}-lt">{{ ucfirst($risk) }}</span>
                                    <small class="text-secondary">{{ number_format((float) $courierFraud['rate'], 1) }}%</small>
                                    <small class="text-secondary">({{ $courierFraud['success'] }}/{{ $courierFraud['total'] }})</small>
                                    @if($fraudReady && $customerPhone)<button type="button" class="btn btn-sm btn-link p-0 mc-fraud-check">Refresh</button>@endif
                                </div>
                            @elseif($fraud)
                                @php($risk = strtolower((string) $fraud->risk))
                                @php($riskClass = match($risk) { 'low', 'safe' => 'success', 'medium', 'moderate' => 'warning', 'high', 'risky', 'fraud' => 'danger', 'new' => 'info', default => 'secondary' })
                                <div class="d-flex align-items-center gap-1 flex-wrap" title="Overall BD Courier risk; no {{ ucfirst($courier) }}-specific row was returned">
                                    <span class="badge bg-{{ $riskClass }}-lt">{{ ucfirst($risk ?: 'Unknown') }}</span>
                                    <small class="text-secondary">Overall {{ number_format((float) $fraud->success_rate, 1) }}%</small>
                                    @if($fraudReady && $customerPhone)<button type="button" class="btn btn-sm btn-link p-0 mc-fraud-check">Refresh</button>@endif
                                </div>
                            @elseif($fraudReady && $customerPhone)
                                <button type="button" class="btn btn-sm btn-outline-primary mc-fraud-check">Check</button>
                            @else
                                <span class="text-secondary">-</span>
                            @endif
                        </td>
                        <td>{{ optional($shipments->get($order->id))->status ?: '-' }}</td>
                        <td>{{ optional($shipments->get($order->id))->consignment_id ?: '-' }}</td>
                        <td>
                            @if(optional($shipments->get($order->id))->consignment_id)
                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                    <span class="badge bg-success-lt">Sent</span>
                                    <button type="button" class="btn btn-sm btn-link p-0 mc-sync-one" data-shipment="{{ optional($shipments->get($order->id))->id }}">Refresh</button>
                                </div>
                            @else
                                <button type="button" class="btn btn-sm btn-primary mc-page-send" data-order="{{ $order->id }}" data-courier="{{ $courier }}" @disabled(!$isReady)>Send</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-secondary py-5">No confirmed order matched your filters.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-core::card.body>
    @if(method_exists($orders, 'links'))<x-core::card.footer>{{ $orders->links() }}</x-core::card.footer>@endif
</x-core::card>
<script>
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const checks = () => [...document.querySelectorAll('.mc-order-check:not(:disabled)')];
    const selected = () => checks().filter(c => c.checked).map(c => Number(c.value));
    const all = document.getElementById('mc-select-all');
    const bulk = document.getElementById('mc-bulk-send');
    const count = document.getElementById('mc-selected-count');
    const autoReload = document.getElementById('mc-auto-reload');
    const reloadButton = document.getElementById('mc-reload-page');
    const syncAllButton = document.getElementById('mc-sync-all');
    let autoReloadTimer = null;
    const update = () => {
        const ids = selected(); count.textContent = `${ids.length} selected`; bulk.disabled = ids.length === 0;
        const available = checks(); all.checked = available.length > 0 && ids.length === available.length; all.indeterminate = ids.length > 0 && ids.length < available.length;
    };
    all?.addEventListener('change', () => { checks().forEach(c => c.checked = all.checked); update(); });
    document.addEventListener('change', e => { if (e.target.matches('.mc-order-check')) update(); });
    const post = async (url, body) => {
        const response = await fetch(url, {method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(body)});
        const json = await response.json().catch(() => ({}));
        if (!response.ok || json.error) throw new Error(json.message || 'Courier request failed.');
        return json;
    };
    document.addEventListener('click', async e => {
        const button = e.target.closest('.mc-page-send'); if (!button) return;
        button.disabled = true;
        try { const json = await post(@json(route('multi-courier.send')), {order_id:Number(button.dataset.order),courier:button.dataset.courier}); window.Botble?.showSuccess?.(json.message); setTimeout(()=>location.reload(),600); }
        catch (error) { button.disabled=false; window.Botble?.showError?.(error.message) || alert(error.message); }
    });
    document.addEventListener('click', async e => {
        const button = e.target.closest('.mc-fraud-check'); if (!button) return;
        const cell = button.closest('.mc-fraud-cell');
        const phone = cell?.dataset.phone || '';
        if (!phone) return;
        button.disabled = true;
        const oldText = button.textContent;
        button.textContent = 'Checking...';
        try {
            const json = await post(@json(route('multi-courier.fraud')), {phone, order_id:Number(cell.dataset.order)});
            const data = json.data || {};
            const risk = String(data.risk || 'unknown').toLowerCase();
            const cls = ['low','safe'].includes(risk) ? 'success' : ['medium','moderate'].includes(risk) ? 'warning' : ['high','risky','fraud'].includes(risk) ? 'danger' : risk === 'new' ? 'info' : 'secondary';
            const rate = Number(data.success_rate || 0).toFixed(1);
            cell.innerHTML = `<div class="d-flex align-items-center gap-1 flex-wrap"><span class="badge bg-${cls}-lt">${risk.charAt(0).toUpperCase()+risk.slice(1)}</span><small class="text-secondary">${rate}%</small><button type="button" class="btn btn-sm btn-link p-0 mc-fraud-check" title="Refresh fraud level">Refresh</button></div>`;
            window.Botble?.showSuccess?.('Fraud level updated.');
        } catch (error) {
            button.disabled = false; button.textContent = oldText;
            window.Botble?.showError?.(error.message) || alert(error.message);
        }
    });


    const autoReloadKey = `multiCourierAutoReload:${location.pathname}`;
    const configureAutoReload = () => {
        clearInterval(autoReloadTimer);
        localStorage.setItem(autoReloadKey, autoReload?.checked ? '1' : '0');
        if (autoReload?.checked) autoReloadTimer = setInterval(() => location.reload(), 30000);
    };
    if (autoReload) {
        autoReload.checked = localStorage.getItem(autoReloadKey) === '1';
        autoReload.addEventListener('change', configureAutoReload);
        configureAutoReload();
    }
    reloadButton?.addEventListener('click', () => location.reload());
    syncAllButton?.addEventListener('click', async () => {
        syncAllButton.disabled = true;
        const original = syncAllButton.innerHTML;
        syncAllButton.textContent = 'Syncing...';
        try {
            const json = await post(@json(route('multi-courier.sync-all')), {});
            window.Botble?.showSuccess?.(json.message);
            setTimeout(() => location.reload(), 700);
        } catch (error) {
            window.Botble?.showError?.(error.message) || alert(error.message);
            syncAllButton.disabled = false;
            syncAllButton.innerHTML = original;
        }
    });
    document.addEventListener('click', async e => {
        const button = e.target.closest('.mc-sync-one'); if (!button) return;
        button.disabled = true;
        const oldText = button.textContent;
        button.textContent = 'Syncing...';
        try {
            const url = @json(route('multi-courier.sync', ['shipment' => '__SHIPMENT__'])).replace('__SHIPMENT__', button.dataset.shipment);
            const json = await post(url, {});
            window.Botble?.showSuccess?.(json.message);
            setTimeout(() => location.reload(), 500);
        } catch (error) {
            button.disabled = false;
            button.textContent = oldText;
            window.Botble?.showError?.(error.message) || alert(error.message);
        }
    });

    bulk?.addEventListener('click', async () => {
        const ids = selected(); if (!ids.length) return;
        bulk.disabled = true; bulk.textContent = 'Sending...';
        try {
            const json = await post(@json(route('multi-courier.bulk-send')), {order_ids:ids,courier:@json($courier)});
            const failed = json.data?.failed || [];
            if (failed.length) {
                const details = failed.slice(0,5).map(x => `#${x.order_id}: ${x.message}`).join('\n');
                window.Botble?.showError?.(`${json.message}\n${details}`) || alert(`${json.message}\n${details}`);
            } else window.Botble?.showSuccess?.(json.message);
            setTimeout(()=>location.reload(),900);
        } catch (error) {
            window.Botble?.showError?.(error.message) || alert(error.message); bulk.disabled=false; bulk.textContent='Send Selected to {{ ucfirst($courier) }}';
        }
    });
    update();
})();
</script>
@endsection
