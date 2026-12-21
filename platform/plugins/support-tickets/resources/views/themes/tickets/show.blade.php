@extends('plugins/member::themes.dashboard.layouts.master')

@section('content')
    <div class="mb-4">
        <a href="{{ route('public.member.support-tickets.index') }}" class="text-decoration-none small">
            ← {{ trans('plugins/support-tickets::ticket.back_list') }}
        </a>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2">
            <div>
                <h4 class="mb-1 fw-bold"><code>{{ $ticket->ticket_number }}</code></h4>
                <p class="text-muted mb-0">{{ $ticket->subject }}</p>
                @if($ticket->related_license_snapshot)
                    <p class="small text-muted mb-0 mt-1">
                        <strong>{{ trans('plugins/support-tickets::ticket.related_product') }}:</strong>
                        {{ $ticket->related_license_snapshot }}
                    </p>
                @endif
            </div>
            <div class="text-end small">
                <div>
                    <span class="{{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusBadgeClasses($ticket->status) }}">
                        {{ \Botble\SupportTickets\Support\SupportTicketsSetting::statusLabel($ticket->status) }}
                    </span>
                    <span class="badge bg-info text-dark">{{ trans('plugins/support-tickets::ticket.priorities.' . $ticket->priority) }}</span>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold d-flex align-items-center gap-2">
            {{ trans('plugins/support-tickets::ticket.attachments') }}
            <span class="badge bg-secondary ms-auto">{{ $ticket->attachments->count() }}</span>
        </div>
        <div class="card-body py-3">
            @if($ticket->attachments->isEmpty())
                <p class="text-muted small mb-0">{{ trans('plugins/support-tickets::ticket.attachments_empty') }}</p>
            @else
                <ul class="mb-0 small">
                    @foreach($ticket->attachments as $att)
                        @php $href = $att->publicDownloadUrl(); @endphp
                        <li class="mb-1">
                            @if($href)
                                <a href="{{ $href }}" target="_blank" rel="noopener">{{ $att->attachmentDisplayName() }}</a>
                            @else
                                <span class="text-muted">{{ $att->attachmentDisplayName() }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">{{ trans('plugins/support-tickets::ticket.conversation') }}</div>
        <div class="card-body">
            @foreach($messages as $msg)
                @php
                    $isStaff = $msg->isFromStaff();
                    $author = $msg->author;
                    $label = $isStaff ? trans('plugins/support-tickets::ticket.staff') : trans('plugins/support-tickets::ticket.you_member');
                    $name = $author
                        ? ($isStaff ? ($author->name ?? $author->username) : $author->name)
                        : '—';
                @endphp
                <div class="border rounded p-3 mb-3 {{ $isStaff ? 'bg-light border-primary' : '' }}">
                    <div class="d-flex justify-content-between small text-muted mb-2">
                        <span><strong>{{ $label }}:</strong> {{ $name }}</span>
                        <span>{{ $msg->created_at?->format('d.m.Y H:i') }}</span>
                    </div>
                    <div class="ticket-message-body ck-content">
                        @if($isStaff)
                            {!! \Botble\Base\Facades\BaseHelper::clean($msg->body) !!}
                        @elseif(! empty($editorEnabled))
                            {!! \Botble\Base\Facades\BaseHelper::clean($msg->body) !!}
                        @else
                            {!! nl2br(e($msg->body)) !!}
                        @endif
                    </div>
                </div>
            @endforeach

            @if($ticket->isOpen())
                <hr class="my-4">
                <h6 class="mb-3">{{ trans('plugins/support-tickets::ticket.send_reply') }}</h6>
                <form method="post" action="{{ route('public.member.support-tickets.reply', $ticket->getKey()) }}">
                    @csrf
                    <div class="mb-3">
                        @if(! empty($editorEnabled))
                            @include('core/base::forms.partials.editor', [
                                'name' => 'message',
                                'value' => old('message'),
                                'attributes' => [
                                    'rows' => 6,
                                    'without-buttons' => true,
                                    'placeholder' => trans('plugins/support-tickets::ticket.message_placeholder'),
                                ],
                            ])
                        @else
                            <textarea name="message" class="form-control" rows="5" required minlength="2" maxlength="20000" placeholder="{{ trans('plugins/support-tickets::ticket.message_placeholder') }}">{{ old('message') }}</textarea>
                        @endif
                        @error('message')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                    @include('plugins/support-tickets::themes.tickets.partials.attachment-field', [
                        'fieldPrefix' => 'reply',
                        'helpKey' => 'attachments_reply_help',
                    ])
                    <button type="submit" class="btn btn-primary">{{ trans('plugins/support-tickets::ticket.send_reply') }}</button>
                </form>
            @else
                <p class="text-muted small mb-0 mt-3">{{ trans('plugins/support-tickets::ticket.closed_no_reply') }}</p>
            @endif
        </div>
    </div>
@endsection
