<?php

declare(strict_types=1);

use Botble\SupportTickets\Models\StTicket;

return [
    'attachments_enabled_default' => true,

    'editor_enabled_default' => true,

    'messages_newest_first_default' => false,

    /**
     * Bootstrap 5 "text-bg-*" / "bg-*" suffix (without prefix).
     *
     * @var array<string, string>
     */
    'status_badges' => [
        StTicket::STATUS_OPEN        => 'primary',
        StTicket::STATUS_PENDING     => 'warning',
        StTicket::STATUS_IN_PROGRESS => 'info',
        StTicket::STATUS_RESOLVED    => 'success',
        StTicket::STATUS_CLOSED      => 'secondary',
    ],
];
