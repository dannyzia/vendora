<?php

namespace Botble\McpAdminApi\Http\Controllers;

use Botble\Base\Events\CreatedContentEvent;
use Botble\Base\Events\DeletedContentEvent;
use Botble\Base\Events\UpdatedContentEvent;
use Botble\Base\Facades\BaseHelper;
use Botble\Ecommerce\Models\Customer;
use Botble\McpAdminApi\Http\Controllers\Concerns\HandlesAdminWrite;
use Botble\McpAdminApi\Http\Requests\SaveCustomerRequest;
use Botble\McpAdminApi\Http\Requests\UpdateCustomerEmailRequest;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Customer create, update, delete, email change and email verification.
 *
 * Every action mirrors Botble\Ecommerce\Http\Controllers\Customers\CustomerController
 * (store, update, destroy, postUpdateEmail, verifyEmail, resendVerificationEmail) and
 * fires the same base content events. Emails are the only panel consequence that
 * cannot be replayed here: verification mail is queued exactly like the panel does,
 * but the API never resends a storefront-facing message on its own.
 */
class CustomerWriteController extends Controller
{
    use HandlesAdminWrite;

    /**
     * @var string[]
     */
    protected const CONTROL_KEYS = [
        'dry_run',
        'confirm_delete',
        'idempotency_key',
        'password_confirmation',
        'is_change_password',
        'dob',
    ];

    public function __construct(
        protected AuditLogger $auditLogger,
        protected IdempotencyService $idempotency,
    ) {}

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        return $this->write($request, null);
    }

    public function update(SaveCustomerRequest $request, int $id): JsonResponse
    {
        return $this->write($request, $id);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'customers.destroy', 'customer', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'customer', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);

        if (! $dryRun && ! $request->boolean('confirm_delete', false)) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'delete_confirmation_required',
                'Live deletes require confirm_delete=true. Re-run with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $customer = Customer::query()->find($id);

        if (! $customer) {
            return $this->reject($request, 'customer', $id, 'customer_not_found', sprintf('No customer with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($customer);

        if ($dryRun) {
            $this->auditSuccess($request, 'customer', $id, $key, true, $before, []);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => null,
                'data' => null,
            ]);
        }

        try {
            DB::transaction(function () use ($customer, $request): void {
                $customer->delete();

                DeletedContentEvent::dispatch(Customer::class, $request, $customer);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'customer_delete_failed',
                'The customer could not be deleted: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'customer', $id, $key, false, $before, []);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => null,
            'data' => ['id' => $id, 'deleted' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * The panel's separate "update email" action, used from the customer and the
     * order screen. It changes nothing but the address and does not touch
     * confirmed_at, exactly like the panel.
     */
    public function updateEmail(UpdateCustomerEmailRequest $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'customers.edit', 'customer', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'customer', $id);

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

        $before = $this->snapshot($customer);
        $email = (string) $request->input('email');
        $after = array_merge($before, ['email' => $email]);
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'customer', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($customer, $email, $request): void {
                $customer->email = $email;
                $customer->save();

                UpdatedContentEvent::dispatch($this->screen(), $request, $customer);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'customer_email_write_failed',
                'The email could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $customer->refresh();
        $saved = $this->snapshot($customer);

        $this->auditSuccess($request, 'customer', $id, $key, false, $before, $saved);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $saved,
            'data' => $saved,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Mirror of CustomerController::verifyEmail: only an unverified customer can be
     * verified, and the panel looks the row up through a `confirmed_at is null`
     * filter, so an already verified customer is not "found".
     */
    public function verifyEmail(Request $request, int $id): JsonResponse
    {
        // The panel guards this action with customers.index, not customers.edit.
        if ($denied = $this->denyMissingPermission($request, 'customers.index', 'customer', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'customer', $id);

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

        if ($customer->confirmed_at !== null) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'email_already_verified',
                'This customer is already verified.',
                422,
                [],
                $key
            );
        }

        $before = $this->snapshot($customer);
        $after = array_merge($before, ['confirmed_at' => Carbon::now()->toDateTimeString()]);
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'customer', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        try {
            DB::transaction(function () use ($customer, $request): void {
                $customer->confirmed_at = Carbon::now();
                $customer->save();

                UpdatedContentEvent::dispatch($this->screen(), $request, $customer);
            });
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'customer_verify_email_failed',
                'The customer could not be verified: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $customer->refresh();
        $saved = $this->snapshot($customer);

        $this->auditSuccess($request, 'customer', $id, $key, false, $before, $saved);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $saved,
            'data' => $saved,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * Mirror of CustomerController::resendVerificationEmail. This queues the real
     * confirmation email, so it is a live action and refuses on an already verified
     * customer with the panel's own message.
     */
    public function resendVerificationEmail(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, 'customers.edit', 'customer', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'customer', $id);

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

        if ($customer->confirmed_at !== null) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'email_already_verified',
                'This customer is already verified, so no verification email was sent.',
                422,
                [],
                $key
            );
        }

        if (empty($customer->email)) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'customer_email_missing',
                'This customer has no email address, so no verification email can be sent.',
                422,
                [],
                $key
            );
        }

        $before = $this->snapshot($customer);
        $dryRun = $request->boolean('dry_run', true);

        if ($dryRun) {
            $this->auditSuccess($request, 'customer', $id, $key, true, $before, ['email_would_be_sent_to' => $customer->email]);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => ['email_would_be_sent_to' => $customer->email],
                'data' => ['email_would_be_sent_to' => $customer->email],
            ]);
        }

        try {
            $customer->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'verification_email_failed',
                'The verification email could not be sent: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }

        $this->auditSuccess($request, 'customer', $id, $key, false, $before, ['verification_email_queued' => true]);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => ['verification_email_queued' => true],
            'data' => ['id' => $id, 'verification_email_queued' => true],
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    protected function write(SaveCustomerRequest $request, ?int $id): JsonResponse
    {
        $isCreate = $id === null;
        $permission = $isCreate ? 'customers.create' : 'customers.edit';

        if ($denied = $this->denyMissingPermission($request, $permission, 'customer', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'customer', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $dryRun = $request->boolean('dry_run', true);
        $changesPassword = $isCreate || $request->boolean('is_change_password');

        $wantsPassword = $isCreate ? true : $changesPassword;

        if ($wantsPassword && ! $request->filled('password')) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'password_required',
                $isCreate
                    ? 'A password is required when creating a customer.'
                    : 'is_change_password=true needs a password and password_confirmation.',
                422,
                [],
                $key
            );
        }

        $data = Arr::except($request->validated(), self::CONTROL_KEYS);

        if (! $changesPassword) {
            unset($data['password']);
        }

        try {
            if ($isCreate) {
                return $this->createCustomer($request, $data, $key, $dryRun);
            }

            return $this->updateCustomer($request, $id, $data, $key, $dryRun);
        } catch (Throwable $exception) {
            return $this->reject(
                $request,
                'customer',
                $id,
                'customer_write_failed',
                'The customer could not be saved: '.$exception->getMessage(),
                500,
                [],
                $key
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function createCustomer(Request $request, array $data, string $key, bool $dryRun): JsonResponse
    {
        $after = array_merge($data, [
            'password' => '***',
            'confirmed_at' => Carbon::now()->toDateTimeString(),
        ]);

        if ($dryRun) {
            $this->auditSuccess($request, 'customer', null, $key, true, [], $after);

            return response()->json([
                'dry_run' => true,
                'before' => null,
                'after' => $after,
                'data' => $after,
            ]);
        }

        /** @var Customer $customer */
        $customer = DB::transaction(function () use ($data, $request): Customer {
            $customer = new Customer;
            $customer->fill($data);
            $customer->confirmed_at = Carbon::now();
            $customer->password = Hash::make((string) $request->input('password'));

            if ($dob = $request->input('dob')) {
                $customer->dob = BaseHelper::parseDate($dob);
            }

            $customer->save();

            CreatedContentEvent::dispatch($this->screen(), $request, $customer);

            return $customer;
        });

        $customer->refresh();
        $saved = $this->snapshot($customer);

        $this->auditSuccess($request, 'customer', (int) $customer->getKey(), $key, false, [], $saved);

        $payload = [
            'dry_run' => false,
            'before' => null,
            'after' => $saved,
            'data' => $saved,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function updateCustomer(Request $request, int $id, array $data, string $key, bool $dryRun): JsonResponse
    {
        $customer = Customer::query()->find($id);

        if (! $customer) {
            return $this->reject($request, 'customer', $id, 'customer_not_found', sprintf('No customer with id %d.', $id), 404, [], $key);
        }

        $before = $this->snapshot($customer);

        if ($dryRun) {
            $after = array_merge($before, $data);

            if ($request->boolean('is_change_password')) {
                $after['password'] = '***';
            }

            if ($dob = $request->input('dob')) {
                $after['dob'] = BaseHelper::parseDate($dob)?->toDateString();
            }

            $this->auditSuccess($request, 'customer', $id, $key, true, $before, $after);

            return response()->json([
                'dry_run' => true,
                'before' => $before,
                'after' => $after,
                'data' => $after,
            ]);
        }

        DB::transaction(function () use ($customer, $data, $request): void {
            $customer->fill(Arr::except($data, ['password']));

            if ($request->boolean('is_change_password')) {
                $customer->password = Hash::make((string) $request->input('password'));
            }

            if ($dob = $request->input('dob')) {
                $customer->dob = BaseHelper::parseDate($dob);
            }

            $customer->save();

            UpdatedContentEvent::dispatch($this->screen(), $request, $customer);
        });

        $customer->refresh();
        $saved = $this->snapshot($customer);

        $this->auditSuccess($request, 'customer', $id, $key, false, $before, $saved);

        $payload = [
            'dry_run' => false,
            'before' => $before,
            'after' => $saved,
            'data' => $saved,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    /**
     * @return array<string, mixed>
     */
    protected function snapshot(Customer $customer): array
    {
        return [
            'id' => (int) $customer->getKey(),
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'avatar' => $customer->avatar,
            'status' => $customer->status?->getValue(),
            'private_notes' => $customer->private_notes,
            'dob' => $customer->dob?->toDateString(),
            'confirmed_at' => $customer->confirmed_at?->toDateTimeString(),
        ];
    }

    /**
     * The ecommerce screen name constant is loaded by the plugin's helpers; the
     * content events only need a stable string when it is missing.
     */
    protected function screen(): string
    {
        return defined('CUSTOMER_MODULE_SCREEN_NAME') ? CUSTOMER_MODULE_SCREEN_NAME : 'customer';
    }
}
