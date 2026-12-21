<?php

declare(strict_types=1);

return [
    'title'             => 'Support tickets',
    'description'       => 'Ticket list, messages, attachments and status display.',
    'menu_name'         => 'Support tickets',
    'menu_description'  => 'Configure ticket behaviour and status badges.',

    'attachments_enabled'      => 'Allow file attachments',
    'attachments_enabled_help' => 'Members can attach files when opening a ticket. Existing attachments remain visible.',

    'editor_enabled'      => 'Rich text editor (member & staff)',
    'editor_enabled_help' => 'When off, plain textarea is used for new tickets, replies and staff messages.',

    'messages_newest_first'      => 'Show newest messages first',
    'messages_newest_first_help' => 'Conversation order on ticket detail (admin and member).',

    'status_badge' => ':status — badge colour',
    'status_label' => ':status — custom label (optional)',
    'status_label_help' => 'Leave empty to use the default translation.',

    'badge_primary'   => 'Primary',
    'badge_secondary' => 'Secondary',
    'badge_success'   => 'Success',
    'badge_danger'    => 'Danger',
    'badge_warning'   => 'Warning',
    'badge_info'      => 'Info',
    'badge_dark'      => 'Dark',
];
