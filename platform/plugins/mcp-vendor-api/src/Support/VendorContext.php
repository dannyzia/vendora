<?php

namespace Botble\McpVendorApi\Support;

use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\Vendor;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The single place controllers read the authenticated vendor and store from.
 * Both are set by EnsureVendorSanctumStore and never come from the request body.
 */
class VendorContext
{
    public static function vendor(Request $request): Vendor
    {
        $vendor = $request->attributes->get('vendor');

        if (! $vendor instanceof Vendor) {
            throw new RuntimeException('The vendor guard did not run for this route.');
        }

        return $vendor;
    }

    public static function store(Request $request): Store
    {
        $store = $request->attributes->get('store');

        if (! $store instanceof Store) {
            throw new RuntimeException('The vendor guard did not run for this route.');
        }

        return $store;
    }
}
