@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
@include('plugins/bd-sms-gateway::partials.alerts')
@include('plugins/bd-sms-gateway::partials.nav')

<style>
    .bd-sms-stat-number {
        width: 48px;
        height: 48px;
        min-width: 48px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(145deg, #206bc4, #174b8a);
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        letter-spacing: .04em;
        box-shadow: 0 5px 12px rgba(32, 107, 196, .20);
    }
</style>

<div class="row row-cards mb-3">
    @foreach ([
        ['Sent today', $stats['today']],
        ['Successful', $stats['sent']],
        ['Delivered', $stats['delivered']],
        ['Failed', $stats['failed']],
    ] as $stat)
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3">
                        <span class="bd-sms-stat-number">
                            {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}
                        </span>

                        <div>
                            <div class="text-secondary">{{ $stat[0] }}</div>
                            <div class="h2 mb-0">{{ number_format($stat[1]) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>

<div class="row row-cards">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">System health</h3>
            </div>

            <div class="list-group list-group-flush">
                @foreach ($checks as $check)
                    @if ($check['ok'])
                        <div class="list-group-item">
                            <div class="d-flex align-items-center">
                                <span class="status-dot status-green me-2"></span>
                                <div class="flex-fill">
                                    <strong>{{ $check['label'] }}</strong>
                                    <div class="text-secondary small">{{ $check['detail'] }}</div>
                                </div>
                                <span class="badge bg-success-lt">Healthy</span>
                            </div>
                        </div>
                    @else
                        <a class="list-group-item list-group-item-action text-reset"
                            href="{{ route('bd-sms.health.show', $check['key']) }}"
                            title="Open solution">
                            <div class="d-flex align-items-center">
                                <span class="status-dot status-red me-2"></span>
                                <div class="flex-fill">
                                    <strong>{{ $check['label'] }}</strong>
                                    <div class="text-secondary small">{{ $check['detail'] }}</div>
                                </div>
                                <span class="badge bg-danger-lt me-2">Needs attention</span>
                                <i class="ti ti-chevron-right text-secondary"></i>
                            </div>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h3 class="card-title">Recent delivery activity</h3>
                <div class="card-actions">
                    <a href="{{ route('bd-sms.logs.index') }}" class="btn btn-sm btn-outline-primary">View all</a>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Recipient</th>
                            <th>Gateway</th>
                            <th>Status</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentLogs as $log)
                            <tr>
                                <td>{{ $log->recipient }}</td>
                                <td>{{ $gateways[$log->gateway]['name'] ?? $log->gateway }}</td>
                                <td>
                                    <span class="badge {{ in_array($log->status, ['sent', 'accepted', 'delivered']) ? 'bg-success-lt' : ($log->status === 'failed' ? 'bg-danger-lt' : 'bg-secondary-lt') }}">
                                        {{ ucfirst($log->status) }}
                                    </span>
                                </td>
                                <td class="text-secondary">{{ $log->created_at?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-secondary py-4">No SMS activity yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
