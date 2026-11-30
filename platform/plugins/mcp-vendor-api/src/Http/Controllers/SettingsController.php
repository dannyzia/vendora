<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Marketplace\Enums\PayoutPaymentMethodsEnum;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\VendorInfo;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UpdatePayoutInformationRequest;
use Botble\McpVendorApi\Http\Requests\UpdateTaxInformationRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * The two settings screens the vendor dashboard offers besides the store profile:
 * tax information and payout details.
 *
 * Stored bank/account values are write-only from the API's point of view. The
 * snapshot reports which fields are filled in, never what they contain, because
 * an account number is financial data that a chat transcript must not carry.
 */
class SettingsController extends Controller
{
    use HandlesVendorWrite;

    public function show(Request $request): JsonResponse
    {
        $store = VendorContext::store($request);

        return $this->dataResponse($this->snapshot($store));
    }

    public function updateTax(UpdateTaxInformationRequest $request): JsonResponse
    {
        $store = VendorContext::store($request);
        $vendorInfo = $this->vendorInfo($store);

        if (! $vendorInfo) {
            return $this->errorResponse(
                'vendor_info_missing',
                'This store has no vendor information record to update.',
                422
            );
        }

        $taxInfo = array_merge((array) ($vendorInfo->tax_info ?? []), $request->taxInfo());

        try {
            $vendorInfo->tax_info = $taxInfo;
            $vendorInfo->save();
        } catch (Throwable $exception) {
            return $this->errorResponse('settings_write_failed', 'The tax information could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse($this->snapshot($store, $vendorInfo->refresh()));
    }

    public function updatePayout(UpdatePayoutInformationRequest $request): JsonResponse
    {
        $store = VendorContext::store($request);
        $vendorInfo = $this->vendorInfo($store);

        if (! $vendorInfo) {
            return $this->errorResponse(
                'vendor_info_missing',
                'This store has no vendor information record to update.',
                422
            );
        }

        $method = $request->method();
        $stored = is_array($vendorInfo->bank_info) ? $vendorInfo->bank_info : [];

        try {
            $vendorInfo->payout_payment_method = $method;
            // Merge, do not replace: switching method must not discard the details
            // already stored for the other methods.
            $vendorInfo->bank_info = array_merge($stored, [$method => $request->bankInfo()]);
            $vendorInfo->save();
        } catch (Throwable $exception) {
            return $this->errorResponse('settings_write_failed', 'The payout information could not be saved: '.$exception->getMessage(), 500);
        }

        return $this->dataResponse($this->snapshot($store, $vendorInfo->refresh()));
    }

    protected function vendorInfo(Store $store): ?VendorInfo
    {
        return VendorInfo::query()->where('customer_id', $store->customer_id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Store $store, ?VendorInfo $vendorInfo = null): array
    {
        $vendorInfo ??= $this->vendorInfo($store);

        $method = $vendorInfo?->payout_payment_method;
        $stored = (array) ($vendorInfo?->bank_info ?? []);
        $values = is_array($stored[$method] ?? null) ? $stored[$method] : [];

        // The dashboard stores one nested array per method. Older rows (and the
        // fixtures created before payout settings existed) hold a single flat
        // field map, which still describes the current method.
        if ($values === [] && $stored !== [] && ! array_filter($stored, 'is_array')) {
            $values = array_filter($stored, fn ($value): bool => is_string($value));
        }

        $filled = array_keys(array_filter(
            $values,
            fn ($value): bool => $value !== null && trim((string) $value) !== ''
        ));

        return [
            'store_id' => (int) $store->getKey(),
            'store_name' => (string) $store->name,
            'tax_information' => (array) ($vendorInfo?->tax_info ?? []),
            'payout' => [
                'payment_method' => $method ?: null,
                'configured_fields' => array_values($filled),
                'has_information' => $filled !== [],
            ],
            'available_payout_methods' => $this->availableMethods(),
        ];
    }

    /**
     * The method keys and the field names each one requires. No stored value is
     * ever part of this map.
     *
     * @return array<string, array{label: string, fields: array<int, string>}>
     */
    protected function availableMethods(): array
    {
        $methods = [];

        foreach (PayoutPaymentMethodsEnum::payoutMethodsEnabled() as $key => $method) {
            $methods[(string) $key] = [
                'label' => (string) $method['label'],
                'fields' => array_map('strval', array_keys((array) $method['fields'])),
            ];
        }

        return $methods;
    }
}
