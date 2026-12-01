<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Facades\MetaBox;
use Botble\Base\Supports\Language;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Http\Requests\UpdateVendorLocaleRequest;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The per-vendor locale the dashboard stores as customer metadata.
 *
 * Reading the available locales also tells a caller whether the platform has more
 * than one language at all, which is what decides if a storefront translation is
 * even reachable for this vendor.
 */
class VendorLanguageController extends Controller
{
    use HandlesVendorWrite;

    public function show(Request $request): JsonResponse
    {
        return $this->dataResponse($this->snapshot($request));
    }

    public function update(UpdateVendorLocaleRequest $request): JsonResponse
    {
        $vendor = VendorContext::vendor($request);
        $locale = (string) $request->input('locale');

        try {
            MetaBox::saveMetaBoxData($vendor, 'locale', $locale);
        } catch (Throwable $exception) {
            Log::error('Vendor MCP locale update failed', [
                'customer_id' => $vendor->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('language_write_failed', 'The language could not be saved.', 500);
        }

        return $this->dataResponse($this->snapshot($request));
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Request $request): array
    {
        $vendor = VendorContext::vendor($request);

        $locales = [];

        foreach (Language::getAvailableLocales() as $locale => $language) {
            $locales[] = [
                'locale' => (string) $locale,
                'name' => (string) ($language['name'] ?? $locale),
            ];
        }

        $current = $vendor->getMetaData('locale', true) ?: app()->getLocale();

        return [
            'locale' => (string) $current,
            'available_locales' => $locales,
            'multilingual' => count($locales) > 1,
        ];
    }
}
