<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Facades\BaseHelper;
use Botble\Base\Facades\DashboardMenu;
use Botble\Ecommerce\Facades\InvoiceHelper;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Http\Requests\SaveInvoiceSettingsRequest;
use Botble\McpAdminApi\Http\Requests\SaveInvoiceTemplateRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\Setting\Facades\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Ecommerce > Settings > Invoices and > Invoice template.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\Settings\InvoiceSettingController
 * (one `performUpdate`: the before/after hooks, the prefixed settings save and the
 * dashboard menu cache clear) and InvoiceTemplateSettingController (write the
 * customised template file, reset it, save `invoice_template_custom_css`).
 *
 * The template content is server-rendered Twig, so a live write is treated as a
 * code change: dry_run by default, confirm_system_change required, and the audit
 * row keeps the length and hash instead of dumping the template into the log.
 *
 * The panel's template preview streams a PDF; JSON cannot carry that, so preview
 * is not exposed and the panel stays the place to look at a rendered invoice.
 */
class InvoiceSettingsController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSystemWrite;

    /**
     * `plugins.ecommerce.general.prefix`.
     */
    protected const SETTING_PREFIX = 'ecommerce_';

    protected const TEMPLATE_CSS_KEY = 'invoice_template_custom_css';

    /**
     * @var string[]
     */
    protected const SETTING_KEYS = [
        'company_name_for_invoicing',
        'company_address_for_invoicing',
        'company_country_for_invoicing',
        'company_state_for_invoicing',
        'company_city_for_invoicing',
        'company_email_for_invoicing',
        'company_phone_for_invoicing',
        'company_tax_id_for_invoicing',
        'company_logo_for_invoicing',
        'using_custom_font_for_invoice',
        'invoice_language_support',
        'enable_invoice_stamp',
        'invoice_code_prefix',
        'disable_order_invoice_until_order_confirmed',
        'invoice_font_family',
        'invoice_date_format',
        'invoice_processing_library',
    ];

    /**
     * @var string[]
     */
    protected const BOOLEAN_KEYS = [
        'using_custom_font_for_invoice',
        'enable_invoice_stamp',
        'disable_order_invoice_until_order_confirmed',
    ];

    protected const CONTROL_KEYS = ['confirm_system_change', 'dry_run'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function settings(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.invoices', 'invoice_settings')) {
            return $denied;
        }

        return response()->json([
            'data' => $this->currentSettings(),
            'supported' => [
                'fonts' => array_values(BaseHelper::getFonts()),
                'date_formats' => InvoiceHelper::supportedDateFormats(),
                'processing_libraries' => ['dompdf', 'mpdf'],
            ],
        ]);
    }

    public function updateSettings(SaveInvoiceSettingsRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.invoices', 'invoice_settings')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'invoice_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $data = Arr::only($request->validated(), self::SETTING_KEYS);
        $dryRun = $request->boolean('dry_run', true);
        $before = $this->currentSettings();
        $after = array_merge($before, $this->normalizeSettings($data));

        if ($dryRun) {
            $this->auditSuccess($request, 'invoice_settings', null, $key, true, $before, $after);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => $after, 'data' => $after]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'invoice_settings', null, $key)) {
            return $gate;
        }

        try {
            do_action('core_before_update_settings', $data, '');

            foreach ($this->normalizeSettings($data) as $settingKey => $value) {
                Setting::set(self::SETTING_PREFIX.$settingKey, $value);
            }

            Setting::save();

            DashboardMenu::clearCaches();

            do_action('core_after_update_settings', $data, '');
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'invoice_settings',
                null,
                'invoice_settings_write_failed',
                'The invoice settings could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'invoice_settings', null, $key, false, $before, $after);

        $body = ['dry_run' => false, 'before' => $before, 'after' => $this->currentSettings(), 'data' => $this->currentSettings()];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    /**
     * The template list plus the effective content of the selected template, which
     * is the customised file when one exists and the shipped template otherwise.
     */
    public function templates(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice-template.index', 'invoice_template')) {
            return $denied;
        }

        $templates = $this->templateList();
        $selected = (string) $request->input('template', array_key_first($templates));

        if (! array_key_exists($selected, $templates)) {
            return $this->errorResponse(
                'invoice_template_not_found',
                sprintf('No invoice template named [%s].', $selected),
                404,
                ['templates' => array_keys($templates)]
            );
        }

        $content = '';

        try {
            $content = InvoiceHelper::getInvoiceTemplate();
        } catch (Throwable) {
            // The template engine needs the PDF library; the write path still works.
        }

        return response()->json([
            'data' => $this->templateSummary($templates),
            'template' => [
                'key' => $selected,
                'label' => $templates[$selected]['label'] ?? $selected,
                'is_customized' => File::exists((string) ($templates[$selected]['customized_path'] ?? '')),
                'content' => $content,
                'variables' => array_keys((array) value($templates[$selected]['variables'] ?? [])),
            ],
            'settings' => [
                self::TEMPLATE_CSS_KEY => setting(self::TEMPLATE_CSS_KEY),
            ],
        ]);
    }

    public function saveTemplate(SaveInvoiceTemplateRequest $request, string $template): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice-template.index', 'invoice_template')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'invoice_template');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $templates = $this->templateList();

        if (! array_key_exists($template, $templates) || empty($templates[$template]['customized_path'])) {
            return $this->reject(
                $request,
                'invoice_template',
                null,
                'invoice_template_not_found',
                sprintf('No invoice template named [%s].', $template),
                422,
                ['templates' => array_keys($templates)],
                $key
            );
        }

        $content = (string) $request->validated()['content'];
        $css = $request->validated()[self::TEMPLATE_CSS_KEY] ?? null;
        $path = (string) $templates[$template]['customized_path'];
        $dryRun = $request->boolean('dry_run', true);

        $before = ['template' => $template, 'is_customized' => File::exists($path)];
        $after = [
            'template' => $template,
            'content_length' => mb_strlen($content),
            'content_hash' => hash('sha256', $content),
            'custom_css_length' => $css === null ? null : mb_strlen((string) $css),
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'invoice_template', null, $key, true, $before, $after);

            return response()->json(['dry_run' => true, 'before' => $before, 'after' => $after, 'data' => $after]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'invoice_template', null, $key)) {
            return $gate;
        }

        try {
            File::ensureDirectoryExists(File::dirname($path));

            BaseHelper::saveFileData($path, $content, false);

            if ($css !== null) {
                Setting::set(self::TEMPLATE_CSS_KEY, (string) $css);
                Setting::save();
            }
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'invoice_template',
                null,
                'invoice_template_write_failed',
                'The invoice template could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'invoice_template', null, $key, false, $before, $after);

        $body = [
            'dry_run' => false,
            'before' => $before,
            'after' => array_merge($after, ['is_customized' => true]),
            'data' => array_merge($after, ['is_customized' => true]),
        ];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    public function resetTemplate(Request $request, string $template): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.invoice-template.index', 'invoice_template')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'invoice_template');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $templates = $this->templateList();

        if (! array_key_exists($template, $templates) || empty($templates[$template]['customized_path'])) {
            return $this->reject(
                $request,
                'invoice_template',
                null,
                'invoice_template_not_found',
                sprintf('No invoice template named [%s].', $template),
                422,
                ['templates' => array_keys($templates)],
                $key
            );
        }

        $path = (string) $templates[$template]['customized_path'];
        $before = ['template' => $template, 'is_customized' => File::exists($path)];
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'invoice_template', null, $key, true, $before, ['is_customized' => false]);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => ['is_customized' => false],
                'data' => ['template' => $template, 'reset' => false],
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'invoice_template', null, $key)) {
            return $gate;
        }

        try {
            if (File::exists($path)) {
                File::delete($path);
            }
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'invoice_template',
                null,
                'invoice_template_reset_failed',
                'The customised invoice template could not be removed: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'invoice_template', null, $key, false, $before, ['is_customized' => false]);

        $body = [
            'dry_run' => false,
            'before' => $before,
            'after' => ['is_customized' => false],
            'data' => ['template' => $template, 'reset' => true],
        ];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function templateList(): array
    {
        return apply_filters('ecommerce_invoice_templates', InvoiceHelper::getDefaultInvoiceTemplatesFilter());
    }

    /**
     * @param  array<string, array<string, mixed>>  $templates
     * @return array<int, array<string, mixed>>
     */
    protected function templateSummary(array $templates): array
    {
        $summary = [];

        foreach ($templates as $key => $template) {
            $path = (string) ($template['customized_path'] ?? '');

            $summary[] = [
                'key' => (string) $key,
                'label' => $template['label'] ?? (string) $key,
                'is_customized' => $path !== '' && File::exists($path),
            ];
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentSettings(): array
    {
        $settings = [];

        foreach (self::SETTING_KEYS as $settingKey) {
            $settings[$settingKey] = setting(self::SETTING_PREFIX.$settingKey);
        }

        return $settings;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    protected function normalizeSettings(array $data): array
    {
        $normalized = [];

        foreach ($data as $settingKey => $value) {
            if (in_array($settingKey, self::BOOLEAN_KEYS, true)) {
                $normalized[$settingKey] = $value ? '1' : '0';

                continue;
            }

            $normalized[$settingKey] = $value === null ? '' : (string) $value;
        }

        return $normalized;
    }
}
