<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Requests;

use Botble\Support\Http\Requests\Request;
use Botble\SupportTickets\Models\StTicket;
use Illuminate\Validation\Rule;

class TicketUpdateRequest extends Request
{
    public function rules(): array
    {
        return [
            'status'          => ['required', Rule::in(array_keys(StTicket::$statuses))],
            'priority'        => ['required', Rule::in(array_keys(StTicket::$priorities))],
            'assigned_to_id'  => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
