<?php

namespace Botble\McpVendorApi\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait ResolvesPagination
{
    protected function perPage(Request $request): int
    {
        $max = (int) config('plugins.mcp-vendor-api.general.pagination.max_per_page', 50);
        $default = (int) config('plugins.mcp-vendor-api.general.pagination.default_per_page', 20);

        $perPage = (int) $request->integer('per_page', min($default, $max));

        return max(1, min($perPage, $max));
    }
}
