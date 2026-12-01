<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Facades\EmailHandler;
use Botble\Ecommerce\Enums\CustomerStatusEnum;
use Botble\Ecommerce\Models\Customer;
use Botble\Marketplace\Enums\StoreStatusEnum;
use Botble\Marketplace\Models\Store;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\BlockVendorRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Vendor block and unblock.
 *
 * Mirrors Botble\Marketplace\Http\Controllers\VendorBlockedController exactly, including
 * its guards and its side effects:
 *
 *  - block only matches a vendor whose customer status is `activated`; unblock only
 *    matches one whose status is `locked`. Anything else is a refusal here, and a 404 in
 *    the panel,
 *  - block sets the customer status to `locked` with a reason and flips the store to
 *    `blocked`, which the Store model turns into "every published product becomes
 *    blocked" through its updating hook,
 *  - unblock clears the reason, sets the customer back to `activated` and the store to
 *    `published`, which republishes the blocked products,
 *  - both send the `vendor-account-blocked` / `vendor-account-unblocked` email through
 *    the same EmailHandler templates the panel uses.
 */
class VendorControlController extends Controller
{
    use HandlesAdminWrite;

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function block(BlockVendorRequest $request, int $id): JsonResponse
    {
        return $this->change($request, $id, true);
    }

    public function unblock(Request $request, int $id): JsonResponse
    {
        return $this->change($request, $id, false);
    }

    protected function change(Request $request, int $id, bool $blocking): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'marketplace.vendors.control', 'vendor', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'vendor', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $expectedStatus = $blocking ? CustomerStatusEnum::ACTIVATED : CustomerStatusEnum::LOCKED;

        $customer = Customer::query()
            ->where('status', $expectedStatus)
            ->where('is_vendor', true)
            ->find($id);

        if (! $customer) {
            return $this->reject(
                $request,
                'vendor',
                $id,
                $blocking ? 'vendor_not_blockable' : 'vendor_not_blocked',
                $blocking
                    ? 'Only an activated vendor can be blocked. The panel only lists vendors whose status is activated.'
                    : 'Only a locked vendor can be unblocked. The panel only lists vendors whose status is locked.',
                422,
                ['id' => $id],
                $key
            );
        }

        // The panel reads `$customer->store`, a hasOne resolved by the marketplace
        // service provider. It is read explicitly here so the lookup does not depend on
        // that resolver having run, and a vendor without a store row still works.
        $store = Store::query()->where('customer_id', $customer->getKey())->first();
        $reason = $blocking ? (string) $request->input('reason') : null;

        $before = [
            'customer_id' => (int) $customer->getKey(),
            'customer_status' => $customer->status?->getValue(),
            'store_id' => $store ? (int) $store->getKey() : null,
            'store_status' => $store?->status?->getValue(),
            'block_reason' => $customer->block_reason,
        ];

        $after = array_merge($before, [
            'customer_status' => $blocking ? CustomerStatusEnum::LOCKED : CustomerStatusEnum::ACTIVATED,
            'store_status' => $store
                ? ($blocking ? StoreStatusEnum::BLOCKED : StoreStatusEnum::PUBLISHED)
                : null,
            'block_reason' => $reason,
            'affected_products' => $store ? $store->products()->where('status', $blocking ? 'published' : 'blocked')->count() : 0,
        ]);

        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'vendor', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($customer, $store, $blocking, $reason): void {
                $customer->block_reason = $reason;
                $customer->status = $blocking ? CustomerStatusEnum::LOCKED : CustomerStatusEnum::ACTIVATED;
                $customer->save();

                if ($store) {
                    $store->update([
                        'status' => $blocking ? StoreStatusEnum::BLOCKED : StoreStatusEnum::PUBLISHED,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'vendor',
                $id,
                'vendor_status_write_failed',
                'The vendor status could not be changed: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $customer->refresh();
        $store?->refresh();

        $state = [
            'customer_id' => (int) $customer->getKey(),
            'customer_status' => $customer->status?->getValue(),
            'store_id' => $store ? (int) $store->getKey() : null,
            'store_status' => $store?->status?->getValue(),
            'block_reason' => $customer->block_reason,
        ];

        // The panel sends these emails as part of the action, so the API does too. A mail
        // failure must not roll the status change back: the vendor is already blocked.
        $mailSent = $this->sendVendorMail($customer, $store, $blocking);

        $state['notification_sent'] = $mailSent;

        $this->auditSuccess($request, 'vendor', $id, $key, false, $before, $state);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $state,
            'data' => $state,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function sendVendorMail(Customer $customer, ?Store $store, bool $blocking): bool
    {
        try {
            $handler = EmailHandler::setModule(MARKETPLACE_MODULE_SCREEN_NAME)
                ->setVariableValues(array_filter([
                    'block_reason' => $customer->block_reason,
                    'block_date' => $blocking ? Carbon::now() : null,
                    'unblock_date' => $blocking ? null : Carbon::now(),
                    'store_name' => $store?->name,
                    'store_phone' => $store?->phone,
                    'store_address' => $store?->full_address,
                    'store_url' => $store?->url,
                ], fn ($value): bool => $value !== null));

            return (bool) $handler->sendUsingTemplate(
                $blocking ? 'vendor-account-blocked' : 'vendor-account-unblocked',
                $customer->email
            );
        } catch (Throwable) {
            return false;
        }
    }
}
