@extends('plugins/member::themes.dashboard.layouts.master')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h4 class="mb-0 fw-bold">{{ trans('plugins/support-tickets::ticket.list_title') }}</h4>
        <a href="{{ route('public.member.support-tickets.create') }}" class="btn btn-primary btn-sm">
            {{ trans('plugins/support-tickets::ticket.create_button') }}
        </a>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            @if($tickets->isEmpty())
                <div class="text-center text-muted py-5 px-3">
                    <p class="mb-3">{{ trans('plugins/support-tickets::ticket.no_tickets') }}</p>
                    <a href="{{ route('public.member.support-tickets.create') }}" class="btn btn-outline-primary btn-sm">
                        {{ trans('plugins/support-tickets::ticket.create_button') }}
                    </a>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">{{ trans('plugins/support-tickets::ticket.ticket_number') }}</th>
                                <th>{{ trans('plugins/support-tickets::ticket.subject') }}</th>
                                <th>{{ trans('core/base::tables.status') }}</th>
                                <th>{{ trans('plugins/support-tickets::ticket.priority') }}</th>
                                <th>{{ trans('plugins/support-tickets::ticket.last_activity') }}</th>
                                <th class="text-end pe-4"></th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($tickets as $t)
                            <tr>
                                <td class="ps-4"><code class="small">{{ $t->ticket_number }}</code></td>
                                <td>{{ \Illuminate\Support\Str::limit((string) $t->subject, 64) }}</td>
                                <td>
                                    <span class="{{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusBadgeClasses($t->status) }}">
                                        {{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusLabel($t->status) }}
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-info text-dark">
                                        {{ trans('plugins/support-tickets::ticket.priorities.' . $t->priority) }}
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    {{ $t->last_activity_at?->format('d.m.Y H:i') ?? '—' }}
                                </td>
                                <td class="text-end pe-4">
                                    <a href="{{ route('public.member.support-tickets.show', $t->getKey()) }}" class="btn btn-sm btn-outline-primary">
                                        {{ trans('core/base::tables.view') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($tickets->hasPages())
                    <div class="card-footer bg-white border-top-0 d-flex justify-content-center py-3">
                        {{ $tickets->withQueryString()->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection
