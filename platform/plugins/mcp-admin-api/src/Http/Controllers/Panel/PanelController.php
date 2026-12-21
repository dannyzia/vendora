<?php

namespace Botble\McpAdminApi\Http\Controllers\Panel;

use Botble\McpAdminApi\Http\Controllers\Ops\OpsController;
use Illuminate\Http\JsonResponse;

/**
 * Base class for the panel screens moved onto the admin MCP in workstreams
 * D3 and D6 to D9.
 *
 * It reuses the same pipeline as the D5 operations controllers: a Botble
 * permission check, a dry run unless the caller says otherwise, an
 * Idempotency-Key for every live write and one audit row per attempt.
 */
abstract class PanelController extends OpsController
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function ok(array $data = []): JsonResponse
    {
        return response()->json([
            'data' => $data === [] ? (object) [] : $data,
        ]);
    }

    /**
     * Only the settings a screen owns may be written through its endpoint.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    protected function filterSettings(array $settings, string $prefix): array
    {
        return array_filter(
            $settings,
            fn ($key) => is_string($key) && str_starts_with($key, $prefix) && ! is_array($settings[$key]),
            ARRAY_FILTER_USE_KEY
        );
    }
}
