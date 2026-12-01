<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\Helper;
use Botble\Marketplace\Enums\MarketplaceModeEnum;
use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\Marketplace\Services\SubscriptionProductVisibilityService;
use Botble\Marketplace\Services\VendorSubscriptionService;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\UpdateMarketplaceSettingsRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Botble\McpAdminApi\Services\SystemSettingService;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Throwable;

/**
 * The marketplace settings that decide how the store makes money.
 *
 * `mode` is the setting that switches commission, subscription and hybrid, and a
 * switch has side effects the raw setting does not: caches and the admin/vendor
 * menus are rebuilt, and leaving subscription mode republishes everything that
 * expiry had unpublished. Those side effects live in
 * MarketplaceSettingController::update in the panel and are mirrored here, because
 * no service exposes them.
 */
class MarketplaceSettingsController extends Controller
{
    use HandlesAdminWrite;

    /**
     * The keys this endpoint owns. Everything else in the marketplace settings
     * screen stays available through the generic settings tool.
     *
     * @var string[]
     */
    protected const SETTING_KEYS = [
        'mode',
        'verify_vendor',
        'enabled_messaging_system',
        'fee_per_order',
        'fee_per_order_fixed',
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
        protected SubscriptionProductVisibilityService $productVisibility,
        protected VendorSubscriptionService $subscriptions,
        protected SystemSettingService $settings,
    ) {}

    public function show(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.settings', 'marketplace_settings')) {
            return $denied;
        }

        return response()->json(['data' => $this->snapshot()]);
    }

    public function update(UpdateMarketplaceSettingsRequest $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.settings', 'marketplace_settings')) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'marketplace_settings');

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), ['dry_run', 'confirm_system_change']);

        if ($data === []) {
            return $this->reject(
                $request,
                'marketplace_settings',
                null,
                'nothing_to_update',
                'Provide at least one setting: mode, verify_vendor, enabled_messaging_system, fee_per_order or fee_per_order_fixed.',
                422,
                [],
                $key
            );
        }

        // A live write changes how the whole store behaves, exactly like the system
        // settings endpoint, so it needs the same second flag.
        if (! $dryRun && ! $request->boolean('confirm_system_change', false)) {
            return $this->reject(
                $request,
                'marketplace_settings',
                null,
                'system_confirmation_required',
                'Live marketplace settings require confirm_system_change=true. Re-run with dry_run=false and confirm_system_change=true after a human approved the change.',
                422,
                [],
                $key
            );
        }

        $before = $this->snapshot();
        $after = array_merge($before, $data);
        $after['mode'] = (string) ($after['mode'] ?? MarketplaceModeEnum::COMMISSION);

        if ($dryRun) {
            $this->auditSuccess($request, 'marketplace_settings', null, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        $previousMode = (string) $before['mode'];

        try {
            $prefixed = [];

            foreach ($data as $settingKey => $value) {
                $prefixed[MarketplaceHelper::getSettingKey($settingKey)] = is_bool($value) ? (int) $value : $value;
            }

            // Reuses the settings writer the system settings tool already uses: it
            // encodes, saves, reloads the store and clears the menu caches.
            $this->settings->write($prefixed);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'marketplace_settings',
                null,
                'marketplace_settings_write_failed',
                'The settings could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $state = $this->snapshot();
        $warnings = [];

        if ($previousMode !== $state['mode']) {
            Helper::clearCache();
            DashboardMenu::clearCaches();

            // Commission mode has no subscriptions, so nothing would ever republish
            // what expiry had unpublished: restore it on the way out.
            if ($state['mode'] === MarketplaceModeEnum::COMMISSION) {
                $this->productVisibility->restoreAll();
            }

            if ($state['has_vendor_subscriptions'] && $state['default_plan'] === null) {
                $warnings[] = 'no_default_plan';
            }
        }

        DashboardMenu::clearCachesForCurrentUser();

        $this->auditSuccess($request, 'marketplace_settings', null, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => $state,
            'warnings' => $warnings,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(): array
    {
        $defaultPlan = $this->subscriptions->defaultPlan();

        return [
            'mode' => MarketplaceHelper::getMode(),
            'mode_options' => EnumValues::of(MarketplaceModeEnum::class),
            'verify_vendor' => (bool) MarketplaceHelper::getSetting('verify_vendor', 1),
            'enabled_messaging_system' => MarketplaceHelper::isEnabledMessagingSystem(),
            'fee_per_order' => (float) MarketplaceHelper::getSetting('fee_per_order', 0),
            'fee_per_order_fixed' => (float) MarketplaceHelper::getSetting('fee_per_order_fixed', 0),
            'has_vendor_subscriptions' => MarketplaceHelper::hasVendorSubscriptions(),
            'default_plan' => $defaultPlan ? [
                'id' => (int) $defaultPlan->getKey(),
                'name' => $defaultPlan->name,
                'is_free' => $defaultPlan->isFree(),
            ] : null,
        ];
    }
}
