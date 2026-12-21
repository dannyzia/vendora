<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Support;

final class SupportTicketsSetting
{
    private static function boolSetting(string $key, bool $default = true): bool
    {
        $def = $default ? '1' : '0';

        return filter_var((string) setting($key, $def), FILTER_VALIDATE_BOOLEAN);
    }

    public static function attachmentsEnabled(): bool
    {
        return self::boolSetting(
            'support_tickets_attachments_enabled',
            (bool) config('plugins.support-tickets.general.attachments_enabled_default', true)
        );
    }

    public static function editorEnabled(): bool
    {
        return self::boolSetting(
            'support_tickets_editor_enabled',
            (bool) config('plugins.support-tickets.general.editor_enabled_default', true)
        );
    }

    public static function messagesNewestFirst(): bool
    {
        return self::boolSetting(
            'support_tickets_messages_newest_first',
            (bool) config('plugins.support-tickets.general.messages_newest_first_default', false)
        );
    }

    /**
     * CSS classes for status badge (Bootstrap 5).
     */
    public static function statusBadgeClasses(string $status): string
    {
        $key = 'support_tickets_badge_' . $status;
        $default = (string) (config('plugins.support-tickets.general.status_badges.' . $status, 'secondary'));
        $variant = (string) setting($key, $default);

        $variant = preg_replace('/[^a-z0-9_-]/', '', strtolower($variant)) ?: 'secondary';

        return 'badge text-bg-' . $variant;
    }

    public static function statusLabel(string $status): string
    {
        $custom = setting('support_tickets_label_' . $status);
        $custom = is_string($custom) ? trim($custom) : '';

        if ($custom !== '') {
            return $custom;
        }

        return trans('plugins/support-tickets::ticket.statuses.' . $status);
    }
}
