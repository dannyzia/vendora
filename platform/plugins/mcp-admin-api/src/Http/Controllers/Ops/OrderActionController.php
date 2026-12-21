<?php

namespace Botble\McpAdminApi\Http\Controllers\Ops;

use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\OrderAddress;
use Botble\Ecommerce\Models\OrderTaxInformation;
use Botble\Ecommerce\Supports\InvoiceHelper;
use Botble\Ecommerce\Supports\OrderHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * The per-order actions on the order detail screen.
 *
 * Each action reuses the helper the panel button calls (OrderHelper for the
 * confirmation email, InvoiceHelper for the invoice PDF and its generation), so
 * a tool call and a panel click produce the same row and the same file. The two
 * rendered documents travel as base64 because a tool call cannot receive a file
 * stream; the print and reorder screens stay browser-only and are not exposed.
 */
class OrderActionController extends OpsController
{
    protected const PERMISSION_EDIT = 'orders.edit';

    protected const PERMISSION_DELETE = 'orders.destroy';

    protected const MAX_DOCUMENT_BYTES = 10 * 1024 * 1024;

    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_DELETE, 'order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order', $id);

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
                'order',
                $id,
                'delete_confirmation_required',
                'Deleting an order removes its products, payments and histories. Resend with dry_run=false and confirm_delete=true after a human approved the delete.',
                422,
                ['id' => $id],
                $key
            );
        }

        $order = Order::query()->find($id);

        if (! $order) {
            return $this->reject($request, 'order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $before = $order->only(['code', 'status', 'amount', 'user_id']);

        if ($dryRun) {
            $this->auditSuccess($request, 'order', $id, $key, true, $before, []);

            return $this->writeResponse(true, $before, []);
        }

        $order->delete();

        $this->auditSuccess($request, 'order', $id, $key, false, $before, []);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => [], 'data' => ['deleted' => true, 'id' => $id]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function sendConfirmationEmail(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_EDIT, 'order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'resend' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $order = Order::query()->find($id);

        if (! $order) {
            return $this->reject($request, 'order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        $after = ['email' => $order->user?->email, 'resend' => (bool) ($validated['resend'] ?? true)];

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'order', $id, $key, true, [], $after);

            return $this->writeResponse(true, [], $after);
        }

        $sent = OrderHelper::sendOrderConfirmationEmail($order, false, true);

        if (! $sent) {
            return $this->reject(
                $request,
                'order',
                $id,
                'order_email_failed',
                trans('plugins/ecommerce::order.error_when_sending_email'),
                502,
                $after,
                $key
            );
        }

        $this->auditSuccess($request, 'order', $id, $key, false, [], $after);

        $payload = ['dry_run' => false, 'before' => [], 'after' => $after, 'data' => ['sent' => true]];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateShippingAddress(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_EDIT, 'order_address', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order_address', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'country' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'zip_code' => ['nullable', 'string', 'max:20'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $address = OrderAddress::query()->with('order')->find($id);

        if (! $address) {
            return $this->reject($request, 'order_address', $id, 'order_address_not_found', sprintf('No order address with id %d.', $id), 404, [], $key);
        }

        if ($address->order && $address->order->status?->getValue() === 'canceled') {
            return $this->reject($request, 'order_address', $id, 'order_canceled', 'The order is canceled; its shipping address can no longer change.', 409, ['id' => $id], $key);
        }

        $before = $address->only(['name', 'email', 'phone', 'country', 'state', 'city', 'address', 'zip_code']);
        $after = array_merge($before, $validated);

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'order_address', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $address->fill(array_intersect_key($validated, $before))->save();

        $this->auditSuccess($request, 'order_address', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $address->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function updateTaxInformation(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_EDIT, 'order_tax', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order_tax', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $validated = $request->validate([
            'company_tax_code' => ['required', 'string', 'min:3', 'max:20'],
            'company_name' => ['required', 'string', 'min:3', 'max:120'],
            'company_address' => ['required', 'string', 'min:3', 'max:255'],
            'company_email' => ['required', 'email', 'min:6', 'max:60'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $tax = OrderTaxInformation::query()->with('order')->find($id);

        if (! $tax) {
            return $this->reject($request, 'order_tax', $id, 'order_tax_information_not_found', sprintf('No order tax information with id %d.', $id), 404, [], $key);
        }

        if ($tax->order && $tax->order->status?->getValue() === 'canceled') {
            return $this->reject($request, 'order_tax', $id, 'order_canceled', 'The order is canceled; its tax information can no longer change.', 409, ['id' => $id], $key);
        }

        $before = $tax->only(['company_tax_code', 'company_name', 'company_address', 'company_email']);
        $after = array_merge($before, array_intersect_key($validated, $before));

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'order_tax', $id, $key, true, $before, $after);

            return $this->writeResponse(true, $before, $after);
        }

        $tax->update(array_intersect_key($validated, $before));

        $this->auditSuccess($request, 'order_tax', $id, $key, false, $before, $after);

        $payload = ['dry_run' => false, 'before' => $before, 'after' => $after, 'data' => $tax->fresh()];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function generateInvoice(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_EDIT, 'order', $id)) {
            return $denied;
        }

        $key = $this->idempotencyKeyOrFail($request, 'order', $id);

        if ($key instanceof JsonResponse) {
            return $key;
        }

        if ($replay = $this->replayResponse($request, $key)) {
            return $replay;
        }

        $order = Order::query()->find($id);

        if (! $order) {
            return $this->reject($request, 'order', $id, 'order_not_found', sprintf('No order with id %d.', $id), 404, [], $key);
        }

        if ($order->isInvoiceAvailable()) {
            return $this->reject($request, 'order', $id, 'invoice_already_exists', 'The order already has an invoice; read it instead of generating another.', 409, ['id' => $id], $key);
        }

        if ($this->isDryRun($request)) {
            $this->auditSuccess($request, 'order', $id, $key, true, [], ['invoice' => 'pending']);

            return $this->writeResponse(true, [], ['invoice' => 'pending']);
        }

        $invoice = InvoiceHelper::store($order);

        $this->auditSuccess($request, 'order', $id, $key, false, [], ['invoice_id' => $invoice?->getKey()]);

        $payload = [
            'dry_run' => false,
            'before' => [],
            'after' => ['invoice_id' => $invoice?->getKey()],
            'data' => $invoice,
        ];

        $this->idempotency->put($request, $key, 200, $payload);

        return response()->json($payload);
    }

    public function invoice(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_EDIT, 'order', $id)) {
            return $denied;
        }

        $order = Order::query()->with('invoice')->find($id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d.', $id), 404, ['id' => $id]);
        }

        if (! $order->isInvoiceAvailable()) {
            return $this->errorResponse('invoice_not_found', 'The order has no invoice yet; generate one first.', 404, ['id' => $id]);
        }

        try {
            $response = InvoiceHelper::downloadInvoice($order->invoice);
        } catch (Throwable $exception) {
            return $this->errorResponse('invoice_render_failed', $exception->getMessage(), 502, ['id' => $id]);
        }

        return $this->fileResponse($response, sprintf('invoice-%s.pdf', (string) $order->invoice->code), 'application/pdf', 'order', $id);
    }

    public function proof(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->denyMissingPermission($request, self::PERMISSION_EDIT, 'order', $id)) {
            return $denied;
        }

        $order = Order::query()->find($id);

        if (! $order) {
            return $this->errorResponse('order_not_found', sprintf('No order with id %d.', $id), 404, ['id' => $id]);
        }

        if (! $order->proof_file) {
            return $this->errorResponse('proof_not_found', 'The order has no uploaded payment proof.', 404, ['id' => $id]);
        }

        $storage = Storage::disk('local');

        if (! $storage->exists($order->proof_file)) {
            return $this->errorResponse('proof_not_found', 'The proof file is missing from storage.', 404, ['id' => $id]);
        }

        $contents = $storage->get($order->proof_file);

        if (strlen((string) $contents) > self::MAX_DOCUMENT_BYTES) {
            return $this->errorResponse('proof_too_large', 'The proof file is above the 10 MB tool limit.', 413, ['id' => $id]);
        }

        return response()->json([
            'data' => [
                'file_name' => basename($order->proof_file),
                'mime_type' => $storage->mimeType($order->proof_file) ?: 'application/octet-stream',
                'size' => strlen((string) $contents),
                'content_base64' => base64_encode((string) $contents),
            ],
        ]);
    }

    /**
     * Turn the panel's download response into base64 the tool can carry.
     */
    protected function fileResponse(mixed $response, string $fileName, string $mimeType, string $targetType, int $id): JsonResponse
    {
        try {
            if ($response instanceof BinaryFileResponse) {
                $contents = (string) file_get_contents($response->getFile()->getPathname());
            } elseif ($response instanceof StreamedResponse) {
                ob_start();
                $response->sendContent();
                $contents = (string) ob_get_clean();
            } elseif (is_object($response) && method_exists($response, 'getContent')) {
                $contents = (string) $response->getContent();
            } else {
                $contents = (string) $response;
            }
        } catch (Throwable $exception) {
            return $this->errorResponse('document_render_failed', $exception->getMessage(), 502, ['id' => $id]);
        }

        if ($contents === '') {
            return $this->errorResponse('document_render_failed', 'The document rendered empty.', 502, ['id' => $id]);
        }

        if (strlen($contents) > self::MAX_DOCUMENT_BYTES) {
            return $this->errorResponse('document_too_large', 'The document is above the 10 MB tool limit.', 413, ['id' => $id]);
        }

        return response()->json([
            'data' => [
                'file_name' => $fileName,
                'mime_type' => $mimeType,
                'size' => strlen($contents),
                'content_base64' => base64_encode($contents),
            ],
        ]);
    }
}
