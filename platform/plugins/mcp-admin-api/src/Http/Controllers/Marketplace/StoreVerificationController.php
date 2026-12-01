<?php

namespace Botble\McpAdminApi\Http\Controllers\Marketplace;

use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\VerifyStoreRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/**
 * Store verification: the trust badge an operator grants after checking a vendor's
 * documents.
 *
 * The panel writes the same four columns from StoreController::verify/unverify and
 * then emails the vendor. The API writes the columns and leaves the email to the
 * panel, so a mail outage can never half-apply a verification.
 */
class StoreVerificationController extends Controller
{
    use HandlesAdminWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function verify(VerifyStoreRequest $request, string|int $id): JsonResponse
    {
        return $this->change($request, $id, true);
    }

    public function unverify(VerifyStoreRequest $request, string|int $id): JsonResponse
    {
        return $this->change($request, $id, false);
    }

    protected function change(VerifyStoreRequest $request, string|int $id, bool $verified): JsonResponse
    {
        $id = (int) $id;

        if ($denied = $this->denyMissingPermission($request, 'marketplace.store.edit', 'store', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'store', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $store = Store::query()->find($id);

        if (! $store instanceof Store) {
            return $this->reject($request, 'store', $id, 'store_not_found', sprintf('No store with id %d.', $id), 404, [], $key);
        }

        if ((bool) $store->is_verified === $verified) {
            return $this->reject(
                $request,
                'store',
                $id,
                $verified ? 'store_already_verified' : 'store_already_unverified',
                $verified
                    ? 'This store is already verified.'
                    : 'This store is not verified, so there is nothing to remove.',
                422,
                ['is_verified' => (bool) $store->is_verified],
                $key
            );
        }

        $dryRun = $request->boolean('dry_run', true);
        $note = $request->validated()['verification_note'] ?? null;
        $before = $this->snapshot($store);
        $after = [
            'is_verified' => $verified,
            'verified_at' => $verified ? now()->toDateTimeString() : null,
            'verified_by' => $verified ? $this->adminId($request) : null,
            'verification_note' => $note,
        ];

        if ($dryRun) {
            $this->auditSuccess($request, 'store', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            $store->is_verified = $verified;
            $store->verified_at = $verified ? now() : null;
            $store->verified_by = $verified ? $this->adminId($request) : null;
            $store->verification_note = $note;
            $store->save();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'store',
                $id,
                'store_verification_failed',
                'The store could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $state = $this->snapshot($store->refresh());

        $this->auditSuccess($request, 'store', $id, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => $state,
            'vendor_notified' => false,
            'note' => 'The vendor email that the panel sends is not sent by this API. Send it from the panel or your own mailer.',
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function adminId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Store $store): array
    {
        return [
            'id' => (int) $store->getKey(),
            'name' => (string) $store->name,
            'is_verified' => (bool) $store->is_verified,
            'verified_at' => $store->verified_at?->toDateTimeString(),
            'verified_by' => $store->verified_by !== null ? (int) $store->verified_by : null,
            'verification_note' => $store->verification_note !== null ? (string) $store->verification_note : null,
        ];
    }
}
