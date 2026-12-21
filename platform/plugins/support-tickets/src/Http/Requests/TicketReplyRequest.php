<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Requests;

use Botble\Support\Http\Requests\Request;
use Botble\SupportTickets\Http\Requests\Concerns\ValidatesTicketAttachmentFields;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Illuminate\Validation\Validator;

class TicketReplyRequest extends Request
{
    use ValidatesTicketAttachmentFields;

    public function withValidator($validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($this->routeIs('public.member.support-tickets.reply')) {
                $this->validateTicketAttachments($v);
            }
        });
    }

    public function rules(): array
    {
        if ($this->routeIs('st-tickets.reply')) {
            return [
                'message' => ['required', 'string', 'max:500000'],
            ];
        }

        if ($this->routeIs('public.member.support-tickets.reply')) {
            $messageRules = SupportTicketsSetting::editorEnabled()
                ? ['required', 'string', 'max:500000']
                : ['required', 'string', 'min:2', 'max:20000'];

            $rules = [
                'message' => $messageRules,
            ];

            if (SupportTicketsSetting::attachmentsEnabled()) {
                $rules['attachments'] = ['nullable', 'array', 'max:5'];
                $rules['attachments.*'] = ['file', 'max:10240'];
                $rules['attachment_media_ids'] = ['nullable', 'array', 'max:5'];
                $rules['attachment_media_ids.*'] = ['integer', 'exists:media_files,id'];
            }

            return $rules;
        }

        return [
            'message' => ['required', 'string', 'min:2', 'max:20000'],
        ];
    }
}
