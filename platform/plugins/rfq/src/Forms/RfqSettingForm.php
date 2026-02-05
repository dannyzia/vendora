<?php

namespace Botble\Rfq\Forms;

use Botble\Base\Forms\FieldOptions\CheckboxFieldOption;
use Botble\Base\Forms\FieldOptions\NumberFieldOption;
use Botble\Base\Forms\FieldOptions\TextFieldOption;
use Botble\Base\Forms\Fields\NumberField;
use Botble\Base\Forms\Fields\OnOffCheckboxField;
use Botble\Base\Forms\Fields\TextField;
use Botble\Rfq\Http\Requests\Settings\RfqSettingRequest;
use Botble\Setting\Forms\SettingForm;

class RfqSettingForm extends SettingForm
{
    public function setup(): void
    {
        parent::setup();

        $this
            ->setSectionTitle(trans('plugins/rfq::rfq.settings.title'))
            ->setSectionDescription(trans('plugins/rfq::rfq.settings.description'))
            ->setValidatorClass(RfqSettingRequest::class)
            ->add(
                'rfq_ai_enabled',
                OnOffCheckboxField::class,
                CheckboxFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_enabled'))
                    ->value($aiEnabled = setting('rfq_ai_enabled', config('plugins.rfq.general.ai_enabled', true)))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_enabled_helper'))
            )
            ->addOpenCollapsible('rfq_ai_enabled', '1', $aiEnabled)
            ->add(
                'rfq_openrouter_api_key',
                TextField::class,
                TextFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.openrouter_api_key'))
                    ->value(setting('rfq_openrouter_api_key', config('plugins.rfq.general.openrouter_api_key')))
                    ->placeholder(trans('plugins/rfq::rfq.settings.openrouter_api_key_placeholder'))
                    ->helperText(trans('plugins/rfq::rfq.settings.openrouter_api_key_helper'))
            )
            ->add(
                'rfq_gemini_api_key',
                TextField::class,
                TextFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.gemini_api_key'))
                    ->value(setting('rfq_gemini_api_key', config('plugins.rfq.general.gemini_api_key')))
                    ->placeholder(trans('plugins/rfq::rfq.settings.gemini_api_key_placeholder'))
                    ->helperText(trans('plugins/rfq::rfq.settings.gemini_api_key_helper'))
            )
            ->add(
                'rfq_ai_primary_model',
                TextField::class,
                TextFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_primary_model'))
                    ->value(setting('rfq_ai_primary_model', config('plugins.rfq.general.ai_primary_model')))
                    ->placeholder(trans('plugins/rfq::rfq.settings.ai_primary_model_placeholder'))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_primary_model_helper'))
            )
            ->add(
                'rfq_ai_large_files_model',
                TextField::class,
                TextFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_large_files_model'))
                    ->value(setting('rfq_ai_large_files_model', config('plugins.rfq.general.ai_large_files_model')))
                    ->placeholder(trans('plugins/rfq::rfq.settings.ai_large_files_model_placeholder'))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_large_files_model_helper'))
            )
            ->add(
                'rfq_ai_fallback_model',
                TextField::class,
                TextFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_fallback_model'))
                    ->value(setting('rfq_ai_fallback_model', config('plugins.rfq.general.ai_fallback_model')))
                    ->placeholder(trans('plugins/rfq::rfq.settings.ai_fallback_model_placeholder'))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_fallback_model_helper'))
            )
            ->add(
                'rfq_ai_max_rows',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_max_rows'))
                    ->value(setting('rfq_ai_max_rows', config('plugins.rfq.general.ai_max_rows', 150)))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_max_rows_helper'))
            )
            ->add(
                'rfq_ai_timeout',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_timeout'))
                    ->value(setting('rfq_ai_timeout', config('plugins.rfq.general.ai_timeout', 45)))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_timeout_helper'))
            )
            ->add(
                'rfq_ai_min_confidence',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_min_confidence'))
                    ->value(setting('rfq_ai_min_confidence', config('plugins.rfq.general.ai_min_confidence', 0.7)))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_min_confidence_helper'))
                    ->attributes(['step' => '0.1', 'min' => '0', 'max' => '1'])
            )
            ->add(
                'rfq_ai_large_file_threshold',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.ai_large_file_threshold'))
                    ->value(setting('rfq_ai_large_file_threshold', config('plugins.rfq.general.ai_large_file_threshold', 150)))
                    ->helperText(trans('plugins/rfq::rfq.settings.ai_large_file_threshold_helper'))
            )
            ->addCloseCollapsible('rfq_ai_enabled', '1')
            ->add(
                'rfq_show_in_menu',
                OnOffCheckboxField::class,
                CheckboxFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.show_in_menu'))
                    ->value(setting('rfq_show_in_menu', true))
                    ->helperText(trans('plugins/rfq::rfq.settings.show_in_menu_helper'))
            )
            ->add(
                'rfq_default_validity_days',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.default_validity_days'))
                    ->value(setting('rfq_default_validity_days', config('plugins.rfq.general.default_validity_days', 30)))
                    ->helperText(trans('plugins/rfq::rfq.settings.default_validity_days_helper'))
            )
            ->add(
                'rfq_max_file_size_mb',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.max_file_size_mb'))
                    ->value(setting('rfq_max_file_size_mb', config('plugins.rfq.general.max_file_size_mb', 10)))
                    ->helperText(trans('plugins/rfq::rfq.settings.max_file_size_mb_helper'))
            )
            ->add(
                'rfq_auto_close_after_days',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.auto_close_after_days'))
                    ->value(setting('rfq_auto_close_after_days', config('plugins.rfq.general.auto_close_after_days', 14)))
                    ->helperText(trans('plugins/rfq::rfq.settings.auto_close_after_days_helper'))
            )
            ->add(
                'rfq_notify_matching_vendors',
                OnOffCheckboxField::class,
                CheckboxFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.notify_matching_vendors'))
                    ->value(setting('rfq_notify_matching_vendors', config('plugins.rfq.general.notify_matching_vendors', true)))
                    ->helperText(trans('plugins/rfq::rfq.settings.notify_matching_vendors_helper'))
            )
            ->add(
                'rfq_max_vendors_per_rfq',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.max_vendors_per_rfq'))
                    ->value(setting('rfq_max_vendors_per_rfq', config('plugins.rfq.general.max_vendors_per_rfq', 20)))
                    ->helperText(trans('plugins/rfq::rfq.settings.max_vendors_per_rfq_helper'))
            )
            ->add(
                'rfq_platform_commission',
                NumberField::class,
                NumberFieldOption::make()
                    ->label(trans('plugins/rfq::rfq.settings.platform_commission'))
                    ->value(setting('rfq_platform_commission', config('plugins.rfq.general.platform_commission', 5)))
                    ->helperText(trans('plugins/rfq::rfq.settings.platform_commission_helper'))
                    ->attributes(['step' => '0.1', 'min' => '0', 'max' => '100'])
            );
    }
}
