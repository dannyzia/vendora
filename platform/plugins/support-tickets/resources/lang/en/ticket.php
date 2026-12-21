<?php

declare(strict_types=1);

return [
    'menu_parent' => 'Support',
    'menu'        => 'Tickets',
    'member_menu' => 'Support tickets',

    'back_list'          => 'Back to list',
    'conversation'       => 'Conversation',
    'staff'              => 'Staff',
    'you_member'         => 'You',
    'reply_as_staff'     => 'Reply as staff',
    'message_placeholder' => 'Write your reply…',
    'send_reply'         => 'Send reply',
    'ticket_settings'    => 'Ticket',
    'priority'           => 'Priority',
    'assigned_to'        => 'Assigned to',
    'unassigned'         => 'Unassigned',
    'customer'           => 'Customer',
    'member'             => 'Member',
    'ticket_number'      => 'Ticket #',
    'subject'            => 'Subject',
    'last_activity'      => 'Last activity',
    'related_product'    => 'Related product / license',
    'related_product_optional' => 'Related product or license (optional)',
    'no_license_selected' => '— Not related to a specific license —',
    'attachments'        => 'Attachments',
    'attachments_empty'   => 'No files attached to this ticket.',
    'attachments_empty_hint' => 'When a customer uploads files while opening a ticket, they appear in this box above the conversation.',
    'attachments_optional' => 'Attachments (optional)',
    'attachments_help'   => 'Up to 5 files: JPG, PNG, GIF, WebP, PDF or ZIP. Max 10 MB each.',
    'attachments_reply_help' => 'Optional when replying. Same types and size limits as when opening a ticket.',
    'attachments_upload_hint' => 'Files are uploaded immediately via the media library (RvMedia). You will see a checkmark next to each file; then submit the form.',
    'attachments_max' => 'You can attach at most 5 files per message.',
    'invalid_attachment_media' => 'One or more selected files are invalid or do not belong to your account.',
    'attachments_disabled' => 'Attachments are disabled in support ticket settings.',
    'upload_failed' => 'File could not be uploaded. Please try another file or check size (max 10 MB).',
    'license_context_unavailable' => 'License selection is not available.',
    'invalid_license_choice' => 'The selected license is invalid.',

    'view_reply_action' => 'View / reply',

    'filter_status' => 'Ticket status',
    'filter_all'    => 'All',

    'notif_new_title'   => 'New support ticket',
    'notif_reply_title' => 'Customer replied — :number',
    'notif_view'        => 'Open ticket',

    'list_title'    => 'My support tickets',
    'create_title'  => 'New ticket',
    'create_button' => 'Open new ticket',
    'no_tickets'    => 'You have no tickets yet.',
    'detail_title'  => 'Ticket',

    'created_success'  => 'Your ticket has been created.',
    'reply_sent'       => 'Reply sent.',
    'closed_no_reply'  => 'This ticket is closed or resolved; you cannot reply.',

    'statuses' => [
        'open'         => 'Open',
        'pending'      => 'Pending',
        'in_progress'  => 'In progress',
        'resolved'     => 'Resolved',
        'closed'       => 'Closed',
    ],

    'priorities' => [
        'low'    => 'Low',
        'normal' => 'Normal',
        'high'   => 'High',
        'urgent' => 'Urgent',
    ],
];
