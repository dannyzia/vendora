<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Ecommerce\Models\Currency;
use Botble\Ecommerce\Services\ExchangeRates\ExchangeRateInterface;
use Botble\Ecommerce\Services\StoreCurrenciesService;
use Botble\Ecommerce\Supports\CurrencySupport;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesSystemWrite;
use Botble\McpAdminApi\Http\Requests\SaveCurrenciesRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Support\SecretMasker;
use Botble\Setting\Facades\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The Ecommerce > Settings > Currencies screen.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\Settings\CurrencySettingController:
 * one save writes the display settings, then hands the currency rows and the ids
 * to delete to StoreCurrenciesService, which is the same service the panel calls.
 * The service trims the code to three characters, clamps decimals and promotes
 * the only remaining currency to the default.
 *
 * Two differences from the panel, both deliberate:
 *
 * - a write that would leave zero currencies is refused before anything is
 *   written, where the panel only checks the submitted list;
 * - `api_layer_api_key` is masked on read and a masked value sent back is ignored,
 *   exactly like the platform settings endpoints, so a key never round-trips.
 */
class CurrencyController extends Controller
{
    use HandlesAdminWrite;
    use HandlesSystemWrite;

    /**
     * `plugins.ecommerce.general.prefix`; read from config here because the helper
     * that reads it returns null outside a fully booted plugin context.
     */
    protected const SETTING_PREFIX = 'ecommerce_';

    /**
     * @var string[]
     */
    protected const SETTING_KEYS = [
        'enable_auto_detect_visitor_currency',
        'add_space_between_price_and_currency',
        'thousands_separator',
        'decimal_separator',
        'use_exchange_rate_from_api',
        'exchange_rate_api_provider',
        'api_layer_api_key',
        'open_exchange_app_id',
    ];

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = [
        'currencies',
        'deleted_currency_ids',
        'confirm_system_change',
        'dry_run',
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected StoreCurrenciesService $storeCurrencies,
        protected SecretMasker $masker,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.currencies', 'currency')) {
            return $denied;
        }

        return response()->json([
            'data' => $this->currencyList(),
            'meta' => ['total' => Currency::query()->count()],
            'settings' => $this->currentSettings(),
            'currency_codes' => array_keys(app(CurrencySupport::class)->currencyCodes()),
        ]);
    }

    public function update(SaveCurrenciesRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.currencies', 'currency')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'currency');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validated();
        $currencies = $this->normalizeCurrencies($validated['currencies']);
        $deleted = array_values(array_unique(array_map('intval', $validated['deleted_currency_ids'] ?? [])));
        $settings = Arr::only($validated, self::SETTING_KEYS);
        $dryRun = $request->boolean('dry_run', true);

        if ($conflict = $this->deleteConflict($currencies, $deleted)) {
            return $this->reject(
                $request,
                'currency',
                $conflict,
                'currency_delete_conflict',
                sprintf('Currency %d is both in the payload and in deleted_currency_ids.', $conflict),
                422,
                ['currency_id' => $conflict],
                $key
            );
        }

        $surviving = Currency::query()->whereNotIn('id', $deleted)->count()
            + count(array_filter($currencies, fn (array $item): bool => empty($item['id'])));

        if ($surviving < 1) {
            return $this->reject(
                $request,
                'currency',
                null,
                'at_least_one_currency_required',
                'The site needs at least one currency. Add a currency in the same call or keep one of the existing rows.',
                422,
                [],
                $key
            );
        }

        $before = [
            'currencies' => $this->currencyList(),
            'settings' => $this->currentSettings(),
        ];
        $after = [
            'currencies' => $currencies,
            'deleted_currency_ids' => $deleted,
            'settings' => $this->masker->maskValues($settings),
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'currency', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'currency', null, $key)) {
            return $gate;
        }

        $skipped = [];

        try {
            $this->storeCurrencies->execute($currencies, $deleted);

            foreach ($settings as $settingKey => $value) {
                $settingKey = (string) $settingKey;

                if ($this->masker->isSecretKey($settingKey) && $this->masker->isMaskPlaceholder($value)) {
                    $skipped[] = $settingKey;

                    continue;
                }

                Setting::set(self::SETTING_PREFIX.$settingKey, $this->encodeSetting($value));
            }

            Setting::save();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'currency',
                null,
                'currency_write_failed',
                'The currency settings could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'currency', null, $key, false, $before, $after);

        $body = [
            'dry_run' => false,
            'before' => $before,
            'after' => [
                'currencies' => $this->currencyList(),
                'settings' => $this->currentSettings(),
            ],
            'data' => $this->currencyList(),
            'skipped_masked_secrets' => $skipped,
        ];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    /**
     * Mirror of EcommerceController@clearCacheCurrencyRates: drop the cached rates
     * and fetch them again. This is the only action on the screen that calls a
     * third-party API, so it is refused unless the provider is configured, and a
     * live call needs confirm_system_change because every non-default price moves.
     */
    public function refreshRates(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'ecommerce.settings.currencies', 'currency')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'currency');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $provider = (string) setting(self::SETTING_PREFIX.'exchange_rate_api_provider', 'none');
        $enabled = $this->truthy(setting(self::SETTING_PREFIX.'use_exchange_rate_from_api', '0'));
        $configured = filled(setting(self::SETTING_PREFIX.'api_layer_api_key'))
            || filled(setting(self::SETTING_PREFIX.'open_exchange_app_id'));

        if (! $enabled || $provider === '' || $provider === 'none' || ! $configured) {
            return $this->reject(
                $request,
                'currency',
                null,
                'exchange_rate_api_not_configured',
                'Refreshing rates needs use_exchange_rate_from_api=1, a provider other than none and its credential. Save those on the currency settings first.',
                422,
                ['provider' => $provider, 'enabled' => $enabled, 'credential_present' => $configured],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'currency', null, $key, true, [], ['provider' => $provider]);

            return response()->json([
                'dry_run' => true,
                'before' => $this->currencyList(),
                'after' => ['provider' => $provider, 'rates_will_be_refetched' => true],
                'data' => ['provider' => $provider],
            ]);
        }

        if ($gate = $this->systemConfirmationOrFail($request, 'currency', null, $key)) {
            return $gate;
        }

        try {
            Cache::forget('currency_exchange_rate');

            app(ExchangeRateInterface::class)->cacheExchangeRates();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'currency',
                null,
                'exchange_rate_refresh_failed',
                'The exchange rates could not be refreshed: '.$exception->getMessage(),
                500,
                ['provider' => $provider],
                $key
            );
        }

        $this->auditSuccess($request, 'currency', null, $key, false, [], ['provider' => $provider]);

        $body = [
            'dry_run' => false,
            'before' => null,
            'after' => ['provider' => $provider, 'refreshed' => true],
            'data' => ['provider' => $provider, 'refreshed' => true],
        ];

        $this->idempotency->put($request, $key, 200, $body);

        return response()->json($body);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function currencyList(): array
    {
        return Currency::query()
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->map(fn (Currency $currency): array => $this->currencySnapshot($currency))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function currencySnapshot(Currency $currency): array
    {
        return [
            'id' => (int) $currency->getKey(),
            'title' => $currency->title,
            'symbol' => $currency->symbol,
            'is_prefix_symbol' => (bool) $currency->is_prefix_symbol,
            'order' => (int) $currency->order,
            'decimals' => (int) $currency->decimals,
            'number_format_style' => $currency->number_format_style,
            'space_between_price_and_currency' => (bool) $currency->space_between_price_and_currency,
            'is_default' => (bool) $currency->is_default,
            'exchange_rate' => (float) $currency->exchange_rate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentSettings(): array
    {
        $defaults = [
            'enable_auto_detect_visitor_currency' => '0',
            'add_space_between_price_and_currency' => '0',
            'thousands_separator' => ',',
            'decimal_separator' => '.',
            'use_exchange_rate_from_api' => '0',
            'exchange_rate_api_provider' => null,
            'api_layer_api_key' => null,
            'open_exchange_app_id' => null,
        ];

        $settings = [];

        foreach ($defaults as $settingKey => $default) {
            $value = setting(self::SETTING_PREFIX.$settingKey, $default);

            $settings[$settingKey] = $this->masker->isSecretKey($settingKey)
                ? $this->masker->maskValue($settingKey, $value)
                : $value;
        }

        return $settings;
    }

    /**
     * Fill the keys StoreCurrenciesService reads directly, so a partial row from a
     * JSON client cannot raise an undefined index inside the panel service.
     *
     * @param  array<int, array<string, mixed>>  $currencies
     * @return array<int, array<string, mixed>>
     */
    protected function normalizeCurrencies(array $currencies): array
    {
        return array_map(
            fn (array $item): array => array_merge([
                'id' => null,
                'is_prefix_symbol' => true,
                'order' => 0,
                'decimals' => 2,
                'number_format_style' => null,
                'space_between_price_and_currency' => false,
                'is_default' => false,
                'exchange_rate' => 1,
            ], $item),
            $currencies
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $currencies
     * @param  array<int, int>  $deleted
     */
    protected function deleteConflict(array $currencies, array $deleted): ?int
    {
        foreach ($currencies as $item) {
            $id = (int) ($item['id'] ?? 0);

            if ($id > 0 && in_array($id, $deleted, true)) {
                return $id;
            }
        }

        return null;
    }

    protected function encodeSetting(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }

    protected function truthy(mixed $value): bool
    {
        return in_array((string) $value, ['1', 'true'], true);
    }
}
