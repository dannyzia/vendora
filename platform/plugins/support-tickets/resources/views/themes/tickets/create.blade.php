@extends('plugins/member::themes.dashboard.layouts.master')

@section('content')
    <div class="mb-4">
        <a href="{{ route('public.member.support-tickets.index') }}" class="text-decoration-none small">
            ← {{ trans('plugins/support-tickets::ticket.back_list') }}
        </a>
        <h4 class="mt-2 mb-0 fw-bold">{{ trans('plugins/support-tickets::ticket.create_title') }}</h4>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form method="post" action="{{ route('public.member.support-tickets.store') }}">
                @csrf
                <div class="mb-3">
                    <label class="form-label">{{ trans('plugins/support-tickets::ticket.subject') }}</label>
                    <input type="text" name="subject" class="form-control" value="{{ old('subject') }}" required maxlength="255">
                    @error('subject')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>

                @if(! empty($licenseChoices))
                    <div class="mb-3">
                        <label class="form-label">{{ trans('plugins/support-tickets::ticket.related_product_optional') }}</label>
                        <select name="related_license_id" class="form-select">
                            <option value="">{{ trans('plugins/support-tickets::ticket.no_license_selected') }}</option>
                            @foreach($licenseChoices as $id => $label)
                                <option value="{{ $id }}" @selected((string) old('related_license_id') === (string) $id)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('related_license_id')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>
                @endif

                <div class="mb-3">
                    <label class="form-label">{{ trans('plugins/support-tickets::ticket.priority') }}</label>
                    <select name="priority" class="form-select">
                        @foreach(\Botble\SupportTickets\Models\StTicket::$priorities as $key => $_)
                            <option value="{{ $key }}" @selected(old('priority', \Botble\SupportTickets\Models\StTicket::PRIORITY_NORMAL) === $key)>
                                {{ trans('plugins/support-tickets::ticket.priorities.' . $key) }}
                            </option>
                        @endforeach
                    </select>
                    @error('priority')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label class="form-label">{{ trans('plugins/support-tickets::ticket.message_placeholder') }}</label>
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
                        <textarea name="message" class="form-control" rows="8" required minlength="10" maxlength="20000">{{ old('message') }}</textarea>
                    @endif
                    @error('message')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>

                @include('plugins/support-tickets::themes.tickets.partials.attachment-field', ['fieldPrefix' => 'create'])

                <button type="submit" class="btn btn-primary">{{ trans('plugins/support-tickets::ticket.create_button') }}</button>
            </form>
        </div>
    </div>
@endsection
