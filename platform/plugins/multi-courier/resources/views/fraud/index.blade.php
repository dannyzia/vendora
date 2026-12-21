@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
<div class="row g-3">
    <div class="col-12">
        <x-core::card>
            <x-core::card.header>
                <div class="d-flex justify-content-between align-items-center w-100">
                    <div>
                        <x-core::card.title>BD Courier Fraud Check</x-core::card.title>
                        <div class="text-secondary small">Search a phone number to view the latest courier breakdown. Previous searches remain below.</div>
                    </div>
                    <span class="badge bg-{{ $isReady ? 'success' : 'secondary' }}">{{ $isReady ? 'API Ready' : 'API Not Ready' }}</span>
                </div>
            </x-core::card.header>
            <x-core::card.body>
                <div class="row g-2 align-items-end">
                    <div class="col-md-9">
                        <label class="form-label">Customer phone number</label>
                        <input id="mc-fraud-phone" class="form-control" placeholder="01XXXXXXXXX" inputmode="numeric">
                    </div>
                    <div class="col-md-3">
                        <button id="mc-fraud-check-page" class="btn btn-primary w-100" type="button">Run Fraud Check</button>
                    </div>
                </div>
                <div id="mc-fraud-error" class="mt-3"></div>
            </x-core::card.body>
        </x-core::card>
    </div>

    <div class="col-12" id="mc-current-result" style="display:none">
        <x-core::card>
            <x-core::card.header>
                <div>
                    <x-core::card.title>Current Search Result</x-core::card.title>
                    <div class="text-secondary small" id="mc-current-phone"></div>
                </div>
            </x-core::card.header>
            <x-core::card.body>
                <div class="row g-3 mb-4">
                    <div class="col-sm-6 col-xl-3"><div class="border rounded p-3 h-100"><div class="text-secondary">Total Orders</div><div class="fs-1 fw-bold" id="mc-total">0</div></div></div>
                    <div class="col-sm-6 col-xl-3"><div class="border rounded p-3 h-100"><div class="text-secondary">Successful</div><div class="fs-1 fw-bold text-success" id="mc-success">0</div></div></div>
                    <div class="col-sm-6 col-xl-3"><div class="border rounded p-3 h-100"><div class="text-secondary">Cancelled</div><div class="fs-1 fw-bold text-danger" id="mc-cancel">0</div></div></div>
                    <div class="col-sm-6 col-xl-3"><div class="border rounded p-3 h-100"><div class="text-secondary">Success Rate</div><div class="fs-1 fw-bold" id="mc-rate">0%</div><div class="mt-2" id="mc-risk"></div></div></div>
                </div>

                <div class="table-responsive">
                    <table class="table table-vcenter card-table mb-0">
                        <thead><tr><th>Courier</th><th>Total</th><th class="text-success">Success</th><th class="text-danger">Cancel</th></tr></thead>
                        <tbody id="mc-breakdown"></tbody>
                    </table>
                </div>
                <div id="mc-no-breakdown" class="text-secondary text-center py-4" style="display:none">Courier-wise breakdown was not returned by BD Courier.</div>
            </x-core::card.body>
        </x-core::card>
    </div>

    <div class="col-12">
        <x-core::card>
            <x-core::card.header>
                <x-core::card.title>Previous Search History</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body class="p-0">
                <div class="table-responsive">
                    <table class="table table-vcenter card-table mb-0">
                        <thead><tr><th>Phone</th><th>Total</th><th>Success</th><th>Cancel</th><th>Rate</th><th>Risk</th><th>Checked At</th></tr></thead>
                        <tbody>
                        @forelse($checks as $check)
                            @php
                                $risk = strtolower((string) ($check->risk ?: 'unknown'));
                                $riskClass = str_contains($risk, 'high') ? 'danger' : (str_contains($risk, 'medium') ? 'warning' : (in_array($risk, ['safe', 'low', 'low_risk'], true) ? 'success' : 'secondary'));
                            @endphp
                            <tr>
                                <td>{{ $check->phone }}</td>
                                <td>{{ $check->total }}</td>
                                <td>{{ $check->success }}</td>
                                <td>{{ $check->cancel }}</td>
                                <td>{{ number_format((float) $check->success_rate, 1) }}%</td>
                                <td><span class="badge bg-{{ $riskClass }}-lt">{{ ucfirst(str_replace('_', ' ', $risk)) }}</span></td>
                                <td>{{ $check->created_at?->format('d M Y, h:i A') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-secondary py-5">No fraud check history found.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-core::card.body>
        </x-core::card>
        @if(method_exists($checks, 'links'))
            <div class="mt-3">{{ $checks->links() }}</div>
        @endif
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('mc-fraud-check-page');
    const phoneInput = document.getElementById('mc-fraud-phone');
    const errorBox = document.getElementById('mc-fraud-error');
    const resultCard = document.getElementById('mc-current-result');

    const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[char]));
    const riskBadge = risk => {
        const value = String(risk || 'unknown').toLowerCase();
        const klass = value.includes('high') ? 'danger' : (value.includes('medium') ? 'warning' : (['safe','low','low_risk'].includes(value) ? 'success' : 'secondary'));
        return `<span class="badge bg-${klass}-lt">${escapeHtml(value.replaceAll('_', ' '))}</span>`;
    };

    async function runCheck() {
        const phone = phoneInput.value.trim();
        if (!phone) {
            errorBox.innerHTML = '<div class="alert alert-warning mb-0">Enter a phone number first.</div>';
            return;
        }

        button.disabled = true;
        button.textContent = 'Checking...';
        errorBox.innerHTML = '';

        try {
            const response = await fetch(@json(route('multi-courier.fraud')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''
                },
                body: JSON.stringify({phone})
            });
            const json = await response.json();
            if (!response.ok || json.error) throw new Error(json.message || 'Check failed');

            const d = json.data || {};
            document.getElementById('mc-current-phone').textContent = d.phone || phone;
            document.getElementById('mc-total').textContent = Number(d.total || 0);
            document.getElementById('mc-success').textContent = Number(d.success || 0);
            document.getElementById('mc-cancel').textContent = Number(d.cancel || 0);
            document.getElementById('mc-rate').textContent = Number(d.success_rate || 0).toFixed(1) + '%';
            document.getElementById('mc-risk').innerHTML = riskBadge(d.risk);

            const rows = Array.isArray(d.breakdown) ? d.breakdown : [];
            const tbody = document.getElementById('mc-breakdown');
            const empty = document.getElementById('mc-no-breakdown');
            tbody.innerHTML = rows.map(row => `<tr><td class="fw-semibold">${escapeHtml(row.courier || 'Unknown')}</td><td>${Number(row.total || 0)}</td><td class="text-success">${Number(row.success || 0)}</td><td class="text-danger">${Number(row.cancel || 0)}</td></tr>`).join('');
            empty.style.display = rows.length ? 'none' : 'block';
            resultCard.style.display = 'block';
            resultCard.scrollIntoView({behavior: 'smooth', block: 'start'});
        } catch (e) {
            errorBox.innerHTML = `<div class="alert alert-danger mb-0">${escapeHtml(e.message)}</div>`;
        } finally {
            button.disabled = false;
            button.textContent = 'Run Fraud Check';
        }
    }

    button?.addEventListener('click', runCheck);
    phoneInput?.addEventListener('keydown', event => {
        if (event.key === 'Enter') runCheck();
    });
});
</script>
@endsection
