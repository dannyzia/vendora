<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Forms\Settings;

use Botble\Base\Forms\FieldOptions\OnOffFieldOption;
use Botble\Base\Forms\FieldOptions\SelectFieldOption;
use Botble\Base\Forms\FieldOptions\TextFieldOption;
use Botble\Base\Forms\Fields\OnOffCheckboxField;
use Botble\Base\Forms\Fields\SelectField;
use Botble\Base\Forms\Fields\TextField;
use Botble\SupportTickets\Http\Requests\Settings\SupportTicketsSettingRequest;
use Botble\SupportTickets\Models\StTicket;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Botble\Setting\Forms\SettingForm;

class SupportTicketsSettingForm extends SettingForm
{
    public function setup(): void
    {
        parent::setup();

        $this
            ->setSectionTitle(trans('plugins/support-tickets::settings.title'))
            ->setSectionDescription(trans('plugins/support-tickets::settings.description'))
            ->setValidatorClass(SupportTicketsSettingRequest::class)
            ->setUrl(route('st-tickets.settings.update'));

        $badgeChoices = [
            'primary'   => trans('plugins/support-tickets::settings.badge_primary'),
            'secondary' => trans('plugins/support-tickets::settings.badge_secondary'),
            'success'   => trans('plugins/support-tickets::settings.badge_success'),
            'danger'    => trans('plugins/support-tickets::settings.badge_danger'),
            'warning'   => trans('plugins/support-tickets::settings.badge_warning'),
            'info'      => trans('plugins/support-tickets::settings.badge_info'),
            'dark'      => trans('plugins/support-tickets::settings.badge_dark'),
        ];

        $this
            ->addOpenCollapsible('st_general', '1', true)
            ->add(
                'support_tickets_attachments_enabled',
                OnOffCheckboxField::class,
                OnOffFieldOption::make()
                    ->label(trans('plugins/support-tickets::settings.attachments_enabled'))
                    ->helperText(trans('plugins/support-tickets::settings.attachments_enabled_help'))
                    ->value(SupportTicketsSetting::attachmentsEnabled())
            )
            ->add(
                'support_tickets_editor_enabled',
                OnOffCheckboxField::class,
                OnOffFieldOption::make()
                    ->label(trans('plugins/support-tickets::settings.editor_enabled'))
                    ->helperText(trans('plugins/support-tickets::settings.editor_enabled_help'))
                    ->value(SupportTicketsSetting::editorEnabled())
            )
            ->add(
                'support_tickets_messages_newest_first',
                OnOffCheckboxField::class,
                OnOffFieldOption::make()
                    ->label(trans('plugins/support-tickets::settings.messages_newest_first'))
                    ->helperText(trans('plugins/support-tickets::settings.messages_newest_first_help'))
                    ->value(SupportTicketsSetting::messagesNewestFirst())
            )
            ->addCloseCollapsible('st_general', '1');

        $this->addOpenCollapsible('st_statuses', '1', true);

        foreach (StTicket::$statuses as $key => $_) {
            $this
                ->add(
                    'support_tickets_badge_' . $key,
                    SelectField::class,
                    SelectFieldOption::make()
                        ->label(trans('plugins/support-tickets::settings.status_badge', ['status' => trans('plugins/support-tickets::ticket.statuses.' . $key)]))
                        ->choices($badgeChoices)
                        ->selected((string) setting(
                            'support_tickets_badge_' . $key,
                            (string) config('plugins.support-tickets.general.status_badges.' . $key, 'secondary')
                        ))
                )
                ->add(
                    'support_tickets_label_' . $key,
                    TextField::class,
                    TextFieldOption::make()
                        ->label(trans('plugins/support-tickets::settings.status_label', ['status' => trans('plugins/support-tickets::ticket.statuses.' . $key)]))
                        ->helperText(trans('plugins/support-tickets::settings.status_label_help'))
                        ->value((string) setting('support_tickets_label_' . $key, ''))
                );
        }

        $this->addCloseCollapsible('st_statuses', '1');
    }
}
