<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Requests;

use Botble\Support\Http\Requests\Request;
use Botble\SupportTickets\Http\Requests\Concerns\ValidatesTicketAttachmentFields;
use Botble\SupportTickets\Models\StTicket;
use Botble\SupportTickets\Support\OptionalMemberLicenses;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class MemberStoreTicketRequest extends Request
{
    use ValidatesTicketAttachmentFields;

    public function withValidator($validator): void
    {
        $validator->after(fn (Validator $v) => $this->validateTicketAttachments($v));
    }

    public function rules(): array
    {
        $messageRules = SupportTicketsSetting::editorEnabled()
            ? ['required', 'string', 'max:500000']
            : ['required', 'string', 'min:10', 'max:20000'];

        $rules = [
            'subject'            => ['required', 'string', 'max:255'],
            'message'            => $messageRules,
            'priority'           => ['nullable', Rule::in(array_keys(StTicket::$priorities))],
            'related_license_id' => ['nullable', 'integer', $this->relatedLicenseRule()],
        ];

        if (SupportTicketsSetting::attachmentsEnabled()) {
            $rules['attachments'] = ['nullable', 'array', 'max:5'];
            // Size in KB (10 MB). Avoid strict mimes — OS MIME detection often rejects valid files.
            $rules['attachments.*'] = ['file', 'max:10240'];
            $rules['attachment_media_ids'] = ['nullable', 'array', 'max:5'];
            $rules['attachment_media_ids.*'] = ['integer', 'exists:media_files,id'];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $id = $this->input('related_license_id');
        if ($id === '' || $id === null) {
            $this->merge(['related_license_id' => null]);
        }
    }

    private function relatedLicenseRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            if (! OptionalMemberLicenses::isAvailable()) {
                $fail(trans('plugins/support-tickets::ticket.license_context_unavailable'));

                return;
            }

            $licenseClass = 'Botble\LicenseManager\Models\LmLicense';

            $memberId = auth('member')->id();
            $ok = $licenseClass::query()
                ->whereKey($value)
                ->where('member_id', $memberId)
                ->exists();

            if (! $ok) {
                $fail(trans('plugins/support-tickets::ticket.invalid_license_choice'));
            }
        };
    }
}
