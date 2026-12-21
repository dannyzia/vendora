<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Services;

use Botble\Base\Models\AdminNotification;
use Botble\SupportTickets\Models\StTicket;
use Illuminate\Support\Str;

final class TicketAdminNotifier
{
    /**
     * Persist directly: event + permission filtering can hide rows for roles that use a reduced permission set.
     */
    public function notifyNewTicket(StTicket $ticket): void
    {
        AdminNotification::query()->create([
            'title'         => trans('plugins/support-tickets::ticket.notif_new_title'),
            'description'   => Str::limit((string) $ticket->subject, 400),
            'action_label'  => trans('plugins/support-tickets::ticket.notif_view'),
            'action_url'    => route('st-tickets.show', ['stTicket' => $ticket->getKey()], true),
            'permission'    => null,
        ]);
    }

    public function notifyMemberReplied(StTicket $ticket): void
    {
        AdminNotification::query()->create([
            'title'         => trans('plugins/support-tickets::ticket.notif_reply_title', ['number' => $ticket->ticket_number]),
            'description'   => Str::limit((string) $ticket->subject, 400),
            'action_label'  => trans('plugins/support-tickets::ticket.notif_view'),
            'action_url'    => route('st-tickets.show', ['stTicket' => $ticket->getKey()], true),
            'permission'    => null,
        ]);
    }
}
