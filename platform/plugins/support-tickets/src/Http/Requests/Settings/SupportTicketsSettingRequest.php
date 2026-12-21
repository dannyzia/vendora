<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Requests\Settings;

use Botble\Support\Http\Requests\Request;
use Botble\SupportTickets\Models\StTicket;
use Illuminate\Validation\Rule;

class SupportTicketsSettingRequest extends Request
{
    public function rules(): array
    {
        $badgeRule = ['nullable', 'string', 'max:32', Rule::in([
            'primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark',
        ])];

        $rules = [
            'support_tickets_attachments_enabled'   => ['nullable', 'in:0,1'],
            'support_tickets_editor_enabled'        => ['nullable', 'in:0,1'],
            'support_tickets_messages_newest_first' => ['nullable', 'in:0,1'],
        ];

        foreach (array_keys(StTicket::$statuses) as $status) {
            $rules['support_tickets_badge_' . $status] = $badgeRule;
            $rules['support_tickets_label_' . $status] = ['nullable', 'string', 'max:120'];
        }

        return $rules;
    }
}
