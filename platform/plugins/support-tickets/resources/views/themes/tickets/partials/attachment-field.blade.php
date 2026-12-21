@php
    /** @var string $fieldPrefix create|reply */
    $fieldPrefix = $fieldPrefix ?? 'ticket';
    /** @var string $helpKey translation key under ticket.* */
    $helpKey = $helpKey ?? 'attachments_help';
@endphp
@if(\Botble\SupportTickets\Support\SupportTicketsSetting::attachmentsEnabled())
    @once
        @push('footer')
            <script>
                window.stTicketBindMediaUpload = window.stTicketBindMediaUpload || function (inputId, hidContainerId, listId) {
                    const uploadUrl = @json(route('public.member.support-tickets.upload-media'));
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    const maxFiles = 5;
                    const input = document.getElementById(inputId);
                    const container = document.getElementById(hidContainerId);
                    const list = listId ? document.getElementById(listId) : null;
                    if (!input || !container) {
                        return;
                    }
                    input.addEventListener('change', async function () {
                        const files = Array.from(input.files || []);
                        for (const file of files) {
                            if (container.querySelectorAll('input[name="attachment_media_ids[]"]').length >= maxFiles) {
                                break;
                            }
                            const fd = new FormData();
                            fd.append('file', file);
                            fd.append('_token', csrf);
                            try {
                                const res = await fetch(uploadUrl, {
                                    method: 'POST',
                                    body: fd,
                                    credentials: 'same-origin',
                                    headers: {
                                        'Accept': 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': csrf,
                                    },
                                });
                                const json = await res.json();
                                if (json.error || !json.data || !json.data.id) {
                                    window.alert(json.message || @json(trans('plugins/support-tickets::ticket.upload_failed')));
                                    continue;
                                }
                                const hid = document.createElement('input');
                                hid.type = 'hidden';
                                hid.name = 'attachment_media_ids[]';
                                hid.value = String(json.data.id);
                                container.appendChild(hid);
                                if (list) {
                                    const li = document.createElement('li');
                                    li.className = 'mb-1';
                                    li.textContent = (json.data.name || file.name) + ' ✓';
                                    list.appendChild(li);
                                }
                            } catch (e) {
                                window.alert(@json(trans('plugins/support-tickets::ticket.upload_failed')));
                            }
                        }
                        input.value = '';
                    });
                };
            </script>
        @endpush
    @endonce

    <div class="mb-4">
        <label class="form-label">{{ trans('plugins/support-tickets::ticket.attachments_optional') }}</label>
        <input
            type="file"
            id="st-attach-input-{{ $fieldPrefix }}"
            class="form-control"
            multiple
            accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.zip,image/jpeg,image/png,image/gif,image/webp,application/pdf,application/zip"
        >
        <div class="form-text">{{ trans('plugins/support-tickets::ticket.' . $helpKey) }}</div>
        <div class="form-text">{{ trans('plugins/support-tickets::ticket.attachments_upload_hint') }}</div>
        <ul class="small mb-0 mt-2 text-muted" id="st-attach-list-{{ $fieldPrefix }}"></ul>
        <div id="st-attach-hids-{{ $fieldPrefix }}"></div>
        @error('attachments')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
        @error('attachment_media_ids')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
    </div>
    @push('footer')
        <script>
            stTicketBindMediaUpload(
                'st-attach-input-{{ $fieldPrefix }}',
                'st-attach-hids-{{ $fieldPrefix }}',
                'st-attach-list-{{ $fieldPrefix }}'
            );
        </script>
    @endpush
@endif
