<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Models\Discount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The discount form's "generate code" button.
 *
 * The panel calls it to fill the code field before the discount is saved, so it
 * writes nothing itself; it only returns a code that is not in use yet. The
 * uniqueness check is the same query the panel runs.
 */
class CouponCodeController extends OpsController
{
    public function generate(Request $request): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'discounts.create', 'coupon_code')) {
            return $denied;
        }

        $validated = $request->validate([
            'length' => ['nullable', 'integer', 'min:6', 'max:32'],
        ]);

        $length = (int) ($validated['length'] ?? 12);
        $attempts = 0;

        do {
            $code = strtoupper(Str::random($length));
            $attempts++;
        } while (Discount::query()->where('code', $code)->exists() && $attempts < 20);

        if ($attempts >= 20 && Discount::query()->where('code', $code)->exists()) {
            return $this->errorResponse(
                'coupon_code_generation_failed',
                'Could not find an unused coupon code; retry the request.',
                503,
                ['attempts' => $attempts]
            );
        }

        return response()->json([
            'data' => ['code' => $code],
        ]);
    }
}
