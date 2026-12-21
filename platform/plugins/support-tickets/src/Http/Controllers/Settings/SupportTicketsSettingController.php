<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Http\Controllers\Settings;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Base\Supports\Breadcrumb;
use Botble\SupportTickets\Forms\Settings\SupportTicketsSettingForm;
use Botble\SupportTickets\Http\Requests\Settings\SupportTicketsSettingRequest;
use Botble\Setting\Http\Controllers\SettingController;

class SupportTicketsSettingController extends SettingController
{
    protected function breadcrumb(): Breadcrumb
    {
        return parent::breadcrumb()
            ->add(trans('plugins/support-tickets::ticket.menu_parent'), route('st-tickets.index'))
            ->add(trans('plugins/support-tickets::settings.title'), route('st-tickets.settings.index'));
    }

    private const TOGGLE_KEYS = [
        'support_tickets_attachments_enabled',
        'support_tickets_editor_enabled',
        'support_tickets_messages_newest_first',
    ];

    public function edit()
    {
        $this->pageTitle(trans('plugins/support-tickets::settings.title'));

        return SupportTicketsSettingForm::create()->renderForm();
    }

    public function update(SupportTicketsSettingRequest $request): BaseHttpResponse
    {
        $data = $request->validated();

        foreach (self::TOGGLE_KEYS as $key) {
            if (! array_key_exists($key, $data)) {
                $data[$key] = '0';
            }
        }

        return $this->performUpdate($data);
    }
}
