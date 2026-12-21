@extends(BaseHelper::getAdminMasterLayoutTemplate())

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-0 d-flex flex-wrap align-items-center gap-2">
                <code>{{ $stTicket->ticket_number }}</code>
                <span class="{{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusBadgeClasses($stTicket->status) }}">
                    {{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusLabel($stTicket->status) }}
                </span>
            </h4>
            <p class="text-muted mb-0">{{ $stTicket->subject }}</p>
        </div>
        <a href="{{ route('st-tickets.index') }}" class="btn btn-secondary">{{ trans('plugins/support-tickets::ticket.back_list') }}</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header fw-bold d-flex flex-wrap align-items-center gap-2">
                    <span>{{ trans('plugins/support-tickets::ticket.attachments') }}</span>
                    <span class="badge bg-secondary ms-auto">{{ $stTicket->attachments->count() }}</span>
                </div>
                <div class="card-body py-3">
                    @if($stTicket->attachments->isEmpty())
                        <p class="text-muted mb-1">{{ trans('plugins/support-tickets::ticket.attachments_empty') }}</p>
                        <p class="small text-muted mb-0">{{ trans('plugins/support-tickets::ticket.attachments_empty_hint') }}</p>
                    @else
                        <ul class="mb-0">
                            @foreach($stTicket->attachments as $att)
                                @php $href = $att->publicDownloadUrl(); $file = $att->mediaFile; @endphp
                                <li class="mb-1">
                                    @if($href)
                                        <a href="{{ $href }}" target="_blank" rel="noopener" class="fw-medium">
                                            {{ $att->attachmentDisplayName() }}
                                        </a>
                                    @else
                                        <span class="text-muted">{{ $att->attachmentDisplayName() }}</span>
                                    @endif
                                    <span class="text-muted small">({{ ($file && $file->getKey()) ? ($file->mime_type ?? '—') : '—' }})</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header fw-bold">{{ trans('plugins/support-tickets::ticket.conversation') }}</div>
                <div class="card-body">
                    @foreach($messages as $msg)
                        @php
                            $isStaff = $msg->isFromStaff();
                            $author = $msg->author;
                            $authorLabel = $isStaff
                                ? trans('plugins/support-tickets::ticket.staff')
                                : trans('plugins/support-tickets::ticket.you_member');
                            $name = $author
                                ? ($isStaff ? ($author->name ?? $author->username) : $author->name)
                                : '—';
                        @endphp
                        <div class="border rounded p-3 mb-3 {{ $isStaff ? 'bg-light border-primary' : 'bg-white' }}">
                            <div class="d-flex justify-content-between small text-muted mb-2">
                                <span><strong>{{ $authorLabel }}:</strong> {{ $name }}</span>
                                <span>{{ $msg->created_at?->format('Y-m-d H:i') }}</span>
                            </div>
                            <div class="ticket-message-body ck-content">
                                @if($isStaff)
                                    {!! BaseHelper::clean($msg->body) !!}
                                @elseif(str_contains((string) $msg->body, '<'))
                                    {!! BaseHelper::clean($msg->body) !!}
                                @else
                                    {!! nl2br(e($msg->body)) !!}
                                @endif
                            </div>
                        </div>
                    @endforeach

                    <hr>
                    <h6>{{ trans('plugins/support-tickets::ticket.reply_as_staff') }}</h6>
                    <form method="post" action="{{ route('st-tickets.reply', $stTicket) }}">
                        @csrf
                        <div class="mb-3">
                            @if(! empty($editorEnabled))
                                @include('core/base::forms.partials.editor', [
                                    'name' => 'message',
                                    'value' => old('message'),
                                    'attributes' => [
                                        'rows' => 8,
                                        'without-buttons' => true,
                                        'placeholder' => trans('plugins/support-tickets::ticket.message_placeholder'),
                                    ],
                                ])
                            @else
                                <textarea name="message" class="form-control" rows="8" required placeholder="{{ trans('plugins/support-tickets::ticket.message_placeholder') }}">{{ old('message') }}</textarea>
                            @endif
                            @error('message')<div class="text-danger small">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn btn-primary">{{ trans('plugins/support-tickets::ticket.send_reply') }}</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header fw-bold">{{ trans('plugins/support-tickets::ticket.ticket_settings') }}</div>
                <div class="card-body">
                    <form method="post" action="{{ route('st-tickets.update', $stTicket) }}">
                        @csrf
                        @method('PUT')
                        <div class="mb-3">
                            <label class="form-label">{{ trans('core/base::tables.status') }}</label>
                            <select name="status" class="form-select" required>
                                @foreach(\Botble\SupportTickets\Models\StTicket::$statuses as $key => $label)
                                    <option value="{{ $key }}" @selected(old('status', $stTicket->status) === $key)>
                                        {{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusLabel($key) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('plugins/support-tickets::ticket.priority') }}</label>
                            <select name="priority" class="form-select" required>
                                @foreach(\Botble\SupportTickets\Models\StTicket::$priorities as $key => $label)
                                    <option value="{{ $key }}" @selected(old('priority', $stTicket->priority) === $key)>
                                        {{ trans('plugins/support-tickets::ticket.priorities.' . $key) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('plugins/support-tickets::ticket.assigned_to') }}</label>
                            <select name="assigned_to_id" class="form-select">
                                <option value="">{{ trans('plugins/support-tickets::ticket.unassigned') }}</option>
                                @foreach($staffUsers as $u)
                                    <option value="{{ $u->getKey() }}" @selected(old('assigned_to_id', $stTicket->assigned_to_id) == $u->getKey())>
                                        {{ $u->name }} ({{ $u->email }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">{{ trans('core/base::forms.save') }}</button>
                    </form>
                </div>
            </div>
            <div class="card mt-3">
                <div class="card-header fw-bold">{{ trans('plugins/support-tickets::ticket.customer') }}</div>
                <div class="card-body small">
                    <p class="mb-1"><strong>{{ trans('plugins/support-tickets::ticket.member') }}:</strong> {{ $stTicket->member?->name ?? '—' }}</p>
                    <p class="mb-1"><strong>Email:</strong> {{ $stTicket->member?->email ?? '—' }}</p>
                    @if($stTicket->related_license_snapshot)
                        <p class="mb-0 mt-2">
                            <strong>{{ trans('plugins/support-tickets::ticket.related_product') }}:</strong><br>
                            {{ $stTicket->related_license_snapshot }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
