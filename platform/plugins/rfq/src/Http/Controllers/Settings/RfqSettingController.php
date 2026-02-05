<?php

namespace Botble\Rfq\Http\Controllers\Settings;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Rfq\Forms\RfqSettingForm;
use Botble\Rfq\Http\Requests\Settings\RfqSettingRequest;
use Botble\Setting\Http\Controllers\SettingController;

class RfqSettingController extends SettingController
{
    public function edit(): string
    {
        $this->pageTitle(trans('plugins/rfq::rfq.settings.title'));

        return RfqSettingForm::create()->renderForm();
    }

    public function update(RfqSettingRequest $request): BaseHttpResponse
    {
        return $this->performUpdate($request->validated());
    }
}
