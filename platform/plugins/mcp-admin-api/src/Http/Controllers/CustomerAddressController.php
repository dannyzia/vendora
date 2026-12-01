<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Ecommerce\Models\Address;
use Botble\Ecommerce\Models\Customer;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveCustomerAddressRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Customer address list, create, update and delete.
 *
 * Mirrors Botble\Ecommerce\Http\Controllers\Customers\AddressController: creating
 * or updating the default address clears the previous default for that customer,
 * and a delete is a plain row delete. The panel's group permission is
 * customers.edit for every address action, so it is used here too.
 */
class CustomerAddressController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = ['dry_run', 'confirm_delete', 'idempotency_key'];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function index(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'customers.index', 'customer', $id)) {
            return $denied;
        }

        $customer = Customer::query()->find($id);

        if (! $customer) {
            return $this->reject($request, 'customer', $id, 'customer_not_found', sprintf('No customer with id %d.', $id), 404);
        }

        $addresses = Address::query()
            ->where('customer_id', $id)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get()
            ->map(fn (Address $address): array => $this->snapshot($address))
            ->all();

        return response()->json([
            'data' => $addresses,
            'pagination' => ['total' => count($addresses)],
        ]);
    }

    public function store(SaveCustomerAddressRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id, null);
    }

    public function update(SaveCustomerAddressRequest $request, int $id, int $addressId): JsonResponse
    {
        return $this->write($request, $id, $addressId);
    }

    public function destroy(Request $request, int $id, int $addressId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'customers.edit', 'customer', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'customer_address', $addressId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $address = $this->findAddress($id, $addressId);

        if (! $address) {
            return $this->reject(
                $request,
                'customer_address',
                $addressId,
                'address_not_found',
                sprintf('No address with id %d on customer %d.', $addressId, $id),
                404,
                [],
                $key
            );
        }

        $before = $this->snapshot($address);
        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'customer_address',
                $addressId,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $addressId],
                $key
            );
        }

        if ($dryRun) {
            $this->auditSuccess($request, 'customer_address', $addressId, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        try {
            DB::transaction(fn () => $address->delete());
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer_address',
                $addressId,
                'address_delete_failed',
                'The address could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'customer_address', $addressId, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $addressId, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function write(SaveCustomerAddressRequest $request, int $id, ?int $addressId): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'customers.edit', 'customer', $id)) {
            return $denied;
        }

        $isCreate = $addressId === null;

        $key = $this->idempotencyKeyOrFail($request, 'customer_address', $addressId);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $customer = Customer::query()->find($id);

        if (! $customer) {
            return $this->reject($request, 'customer', $id, 'customer_not_found', sprintf('No customer with id %d.', $id), 404, [], $key);
        }

        $address = null;

        if (! $isCreate) {
            $address = $this->findAddress($id, (int) $addressId);

            if (! $address) {
                return $this->reject(
                    $request,
                    'customer_address',
                    $addressId,
                    'address_not_found',
                    sprintf('No address with id %d on customer %d.', $addressId, $id),
                    404,
                    [],
                    $key
                );
            }
        }

        $dryRun = $request->boolean('dry_run', true);
        $data = Arr::except($request->validated(), self::CONTROL_KEYS);
        $data['customer_id'] = $id;
        $data['is_default'] = $request->boolean('is_default', false) ? 1 : 0;

        $before = $address ? $this->snapshot($address) : null;
        $after = $this->plan($before ?? [], $data);

        if ($dryRun) {
            $this->auditSuccess($request, 'customer_address', $addressId, $key, true, $before ?? [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use (&$address, $data, $id): void {
                if ($data['is_default'] === 1) {
                    Address::query()
                        ->where(['is_default' => 1, 'customer_id' => $id])
                        ->update(['is_default' => 0]);
                }

                if (! $address) {
                    $address = new Address;
                }

                $address->fill($data);
                $address->save();
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer_address',
                $addressId,
                'address_write_failed',
                'The address could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        /** @var Address $saved */
        $saved = $address;
        $saved->refresh();
        $afterState = $this->snapshot($saved);

        $this->auditSuccess($request, 'customer_address', (int) $saved->getKey(), $key, false, $before ?? [], $afterState);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $afterState,
            'data' => $afterState,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function findAddress(int $customerId, int $addressId): ?Address
    {
        return Address::query()
            ->where('customer_id', $customerId)
            ->where('id', $addressId)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Address $address): array
    {
        return [
            'id' => (int) $address->getKey(),
            'customer_id' => (int) $address->customer_id,
            'name' => $address->name,
            'email' => $address->email,
            'phone' => $address->phone,
            'country' => $address->country,
            'state' => $address->state,
            'city' => $address->city,
            'address' => $address->address,
            'zip_code' => $address->zip_code,
            'is_default' => (int) $address->is_default,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function plan(array $before, array $data): array
    {
        $after = array_merge($before, $data);

        if (($after['is_default'] ?? 0) === 1) {
            $after['clears_previous_default'] = true;
        }

        return $after;
    }
}
