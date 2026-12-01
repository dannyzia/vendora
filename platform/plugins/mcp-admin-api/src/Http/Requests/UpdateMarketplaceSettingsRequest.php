<?php

namespace Botble\McpAdminApi\Http\Requests;

use Botble\Marketplace\Enums\MarketplaceModeEnum;
use Botble\McpAdminApi\Support\EnumValues;
use Illuminate\Validation\Rule;

/**
 * The marketplace settings an operator can change through the API.
 *
 * The list is deliberately narrow: these are the keys whose value changes vendor
 * behaviour or the money model. Everything else in the marketplace settings
 * screen stays reachable through the generic `admin_settings` tool with
 * group=marketplace, which does not apply the mode-switch side effects.
 */
class UpdateMarketplaceSettingsRequest extends McpWriteRequest
{
    protected function auditTargetType(): string
    {
        return 'marketplace_settings';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mode' => ['sometimes', 'string', Rule::in(EnumValues::of(MarketplaceModeEnum::class))],
            'verify_vendor' => ['sometimes', 'boolean'],
            'enabled_messaging_system' => ['sometimes', 'boolean'],
            'fee_per_order' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'fee_per_order_fixed' => ['sometimes', 'numeric', 'min:0'],
            'dry_run' => ['sometimes', 'boolean'],
            'confirm_system_change' => ['sometimes', 'boolean'],
        ];
    }
}
