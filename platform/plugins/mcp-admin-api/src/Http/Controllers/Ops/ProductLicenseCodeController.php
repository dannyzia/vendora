<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Enums\ProductLicenseCodeStatusEnum;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductLicenseCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Product → License codes.
 *
 * A license code is a key a customer receives with a digital product, so the
 * panel refuses to edit or delete a code that was already handed out and refuses
 * manual rows on a product that generates its own. Both rules live here too.
 * Bulk generation is capped at 100 rows per call, exactly like the panel form,
 * and returns the rows it created.
 */
class ProductLicenseCodeController extends OpsController
{
    protected const PERMISSION = 'products.edit';

    protected const PERMISSION_READ = 'products.index';

    public function index(Request $request, int $productId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_READ, 'product', $productId)) {
            return $denied;
        }

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->errorResponse('product_not_found', sprintf('No product with id %d.', $productId), 404, ['id' => $productId]);
        }

        $pagination = $this->pagination($request);

        $query = ProductLicenseCode::query()->where('product_id', $productId)->latest('id');
        $total = (clone $query)->count();

        return response()->json([
            'data' => [
                'product_id' => $productId,
                'license_code_type' => $product->license_code_type,
                'license_codes' => $query->forPage($pagination['page'], $pagination['per_page'])->get(),
                'available' => ProductLicenseCode::query()
                    ->where('product_id', $productId)
                    ->where('status', ProductLicenseCodeStatusEnum::AVAILABLE)
                    ->count(),
                'statuses' => ProductLicenseCodeStatusEnum::values(),
            ],
            'pagination' => $pagination + ['total' => $total],
        ]);
    }

    public function store(Request $request, int $productId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'license_code' => ['required', 'string', 'max:255', 'unique:ec_product_license_codes,license_code'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->reject($request, 'product', $productId, 'product_not_found', sprintf('No product with id %d.', $productId), 404, [], $key);
        }

        if ($product->license_code_type === 'auto_generate') {
            return $this->reject(
                $request,
                'product',
                $productId,
                'license_code_auto_generate',
                'This product generates its own license codes; manual rows cannot be added.',
                422,
                ['product_id' => $productId],
                $key
            );
        }

        $after = ['license_code' => $validated['license_code']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $code = $product->licenseCodes()->create([
            'license_code' => $validated['license_code'],
            'status' => ProductLicenseCodeStatusEnum::AVAILABLE,
        ]);

        $this->auditSuccess($request, 'product', $productId, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => $code];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function update(Request $request, int $productId, int $codeId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'license_code' => ['required', 'string', 'max:255'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $code = ProductLicenseCode::query()->where('product_id', $productId)->find($codeId);

        if (! $code) {
            return $this->reject($request, 'product', $productId, 'license_code_not_found', sprintf('No license code %d for product %d.', $codeId, $productId), 404, [], $key);
        }

        if ($code->isUsed()) {
            return $this->reject($request, 'product', $productId, 'license_code_in_use', 'A license code that was already delivered cannot be edited.', 422, ['id' => $codeId], $key);
        }

        $taken = ProductLicenseCode::query()
            ->where('license_code', $validated['license_code'])
            ->whereKeyNot($code->getKey())
            ->exists();

        if ($taken) {
            return $this->reject($request, 'product', $productId, 'license_code_duplicate', 'Another license code already uses that value.', 422, ['license_code' => $validated['license_code']], $key);
        }

        $before = ['license_code' => $code->license_code];
        $after = ['license_code' => $validated['license_code']];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $code->update(['license_code' => $validated['license_code']]);

        $this->auditSuccess($request, 'product', $productId, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $code->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function destroy(Request $request, int $productId, int $codeId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'product',
                $productId,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $codeId],
                $key
            );
        }

        $code = ProductLicenseCode::query()->where('product_id', $productId)->find($codeId);

        if (! $code) {
            return $this->reject($request, 'product', $productId, 'license_code_not_found', sprintf('No license code %d for product %d.', $codeId, $productId), 404, [], $key);
        }

        if ($code->isUsed()) {
            return $this->reject($request, 'product', $productId, 'license_code_in_use', 'A license code that was already delivered cannot be deleted.', 422, ['id' => $codeId], $key);
        }

        $before = ['license_code' => $code->license_code, 'status' => $code->status?->getValue()];

        if ($dryRun) {
            $this->auditSuccess($request, 'product', $productId, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $code->delete();

        $this->auditSuccess($request, 'product', $productId, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $codeId]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function bulkGenerate(Request $request, int $productId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'format' => ['required', 'string', 'in:uuid,alphanumeric,numeric,custom'],
            'pattern' => ['nullable', 'required_if:format,custom', 'string', 'max:50'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_large_change' => ['nullable', 'boolean'],
        ]);

        $product = Product::query()->find($productId);

        if (! $product) {
            return $this->reject($request, 'product', $productId, 'product_not_found', sprintf('No product with id %d.', $productId), 404, [], $key);
        }

        if ($product->license_code_type === 'auto_generate') {
            return $this->reject(
                $request,
                'product',
                $productId,
                'license_code_auto_generate',
                'This product generates its own license codes; rows cannot be generated here.',
                422,
                ['product_id' => $productId],
                $key
            );
        }

        $after = ['quantity' => (int) $validated['quantity'], 'format' => $validated['format'], 'pattern' => $validated['pattern'] ?? null];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'product', $productId, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        if (! $request->boolean('confirm_large_change', false)) {
            return $this->reject(
                $request,
                'product',
                $productId,
                'large_change_confirmation_required',
                'Generating license codes creates rows that are handed to customers. Resend with confirm_large_change=true after a human approved it.',
                422,
                ['required_field' => 'confirm_large_change'] + $after,
                $key
            );
        }

        $created = [];
        $attempts = 0;
        $maxAttempts = ((int) $validated['quantity']) * 10;

        while (count($created) < (int) $validated['quantity'] && $attempts < $maxAttempts) {
            $attempts++;
            $value = $this->generate($validated['format'], $validated['pattern'] ?? null);

            if (in_array($value, $created, true) || ProductLicenseCode::query()->where('license_code', $value)->exists()) {
                continue;
            }

            $created[] = $value;
        }

        if ($created !== []) {
            ProductLicenseCode::query()->insert(array_map(fn (string $value): array => [
                'product_id' => $productId,
                'license_code' => $value,
                'status' => ProductLicenseCodeStatusEnum::AVAILABLE,
                'created_at' => now(),
                'updated_at' => now(),
            ], $created));
        }

        $this->auditSuccess($request, 'product', $productId, $key, false, [], $after + ['generated' => count($created)]);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => $after,
            'data' => ['generated' => count($created), 'requested' => (int) $validated['quantity'], 'codes' => $created],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function bulkDelete(Request $request, int $productId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION, 'product', $productId)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'product', $productId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'dry_run' => ['nullable', 'boolean'],
            'confirm_delete' => ['nullable', 'boolean'],
        ]);

        $dryRun = $this->isDryRun($request);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'product',
                $productId,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['ids' => $validated['ids']],
                $key
            );
        }

        $deletable = ProductLicenseCode::query()
            ->where('product_id', $productId)
            ->whereIn('id', $validated['ids'])
            ->where('status', ProductLicenseCodeStatusEnum::AVAILABLE)
            ->pluck('id')
            ->all();

        if ($deletable === []) {
            return $this->reject($request, 'product', $productId, 'no_deletable_license_codes', 'None of those rows exist for this product or they were already delivered.', 422, ['ids' => $validated['ids']], $key);
        }

        $before = ['ids' => $deletable, 'skipped' => count($validated['ids']) - count($deletable)];

        if ($dryRun) {
            $this->auditSuccess($request, 'product', $productId, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        ProductLicenseCode::query()->whereIn('id', $deletable)->delete();

        $this->auditSuccess($request, 'product', $productId, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => count($deletable)]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function generate(string $format, ?string $pattern): string
    {
        return match ($format) {
            'uuid' => (string) Str::uuid(),
            'alphanumeric' => strtoupper(Str::random(12)),
            'numeric' => (string) random_int(100000000000, 999999999999),
            'custom' => $this->custom($pattern),
            default => (string) Str::uuid(),
        };
    }

    /**
     * A custom pattern keeps its literal text; `#` becomes a digit and `X` a
     * letter, with 8 random characters appended when the pattern has neither.
     */
    protected function custom(?string $pattern): string
    {
        $pattern = (string) $pattern;
        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $result = '';
        $replaced = false;

        foreach (str_split($pattern) as $character) {
            if ($character === '#') {
                $result .= (string) random_int(0, 9);
                $replaced = true;

                continue;
            }

            if ($character === 'X') {
                $result .= $letters[random_int(0, 25)];
                $replaced = true;

                continue;
            }

            $result .= $character;
        }

        return $replaced ? $result : $result.strtoupper(Str::random(8));
    }
}
