<?php

namespace Botble\McpVendorApi\Http\Controllers;

use Botble\Base\Supports\Pdf;
use Botble\Ecommerce\Facades\InvoiceHelper;
use Botble\Ecommerce\Http\Controllers\PrintShippingLabelController;
use Botble\Ecommerce\Models\Invoice;
use Botble\Ecommerce\Models\Order;
use Botble\Ecommerce\Models\Shipment;
use Botble\McpVendorApi\Http\Controllers\Concerns\HandlesVendorWrite;
use Botble\McpVendorApi\Support\VendorContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * The three documents the dashboard lets a vendor open: the order invoice, the
 * shipping label and the customer's payment proof.
 *
 * A file cannot travel over MCP, so the bytes are returned base64 encoded with
 * their mime type, and a document larger than the cap is refused rather than
 * truncated. The rendering itself is the platform's: the invoice helper and the
 * label controller are invoked as they are, never re-rendered here.
 */
class OrderDocumentController extends Controller
{
    use HandlesVendorWrite;

    /**
     * Largest document the endpoint will carry, in bytes. A base64 payload is a
     * third larger again, so this keeps one tool result inside what a connector
     * can reasonably hold.
     */
    protected const MAX_BYTES = 8388608;

    public function show(Request $request, int $id, string $document): JsonResponse
    {
        $store = VendorContext::store($request);
        $order = $this->orderFor($store, $id);

        if (! $order instanceof Order) {
            return $this->errorResponse('order_not_found', 'No order of this store has that id.', 404);
        }

        return match ($document) {
            'invoice' => $this->invoice($order),
            'shipping_label' => $this->shippingLabel($order),
            'payment_proof' => $this->paymentProof($order),
            default => $this->errorResponse(
                'unknown_document',
                'document must be one of: invoice, shipping_label, payment_proof.',
                422
            ),
        };
    }

    protected function invoice(Order $order): JsonResponse
    {
        // The relation is declared withDefault(), so a missing invoice yields an
        // unsaved model rather than null; exists is what says an invoice is real.
        $invoice = $order->invoice;

        if (! $invoice instanceof Invoice || ! $invoice->exists) {
            return $this->errorResponse(
                'invoice_missing',
                'This order has no invoice yet.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        return $this->document(
            $order,
            'invoice',
            'invoice-'.$order->code.'.pdf',
            fn () => InvoiceHelper::downloadInvoice($invoice)
        );
    }

    protected function shippingLabel(Order $order): JsonResponse
    {
        $shipment = Shipment::query()
            ->where('order_id', $order->getKey())
            ->orderByDesc('id')
            ->first();

        if (! $shipment) {
            return $this->errorResponse(
                'shipment_not_found',
                'This order has no shipment yet, so it has no label to print.',
                404,
                ['order_id' => (int) $order->getKey()]
            );
        }

        return $this->document(
            $order,
            'shipping_label',
            'shipping-label-'.$order->code.'.pdf',
            fn () => app(PrintShippingLabelController::class)($shipment, app(Pdf::class))
        );
    }

    protected function paymentProof(Order $order): JsonResponse
    {
        $path = (string) $order->proof_file;

        if ($path === '') {
            return $this->errorResponse(
                'proof_missing',
                'This order has no payment proof attached.',
                422,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $storage = Storage::disk('local');

        if (! $storage->exists($path)) {
            return $this->errorResponse(
                'proof_not_found',
                'The payment proof file is missing from storage.',
                404,
                ['order_id' => (int) $order->getKey()]
            );
        }

        $bytes = (string) $storage->get($path);

        return $this->encode(
            $order,
            'payment_proof',
            basename($path),
            $bytes,
            $storage->mimeType($path) ?: 'application/octet-stream'
        );
    }

    /**
     * Run a platform renderer and capture its bytes. Both renderers return a
     * streamed download response, so the payload is read from whichever shape they
     * produced instead of assuming one.
     *
     * @param  callable(): mixed  $renderer
     */
    protected function document(Order $order, string $document, string $fileName, callable $renderer): JsonResponse
    {
        try {
            $result = $renderer();
        } catch (Throwable $exception) {
            Log::error('Vendor MCP document rendering failed', [
                'order_id' => $order->getKey(),
                'document' => $document,
                'message' => $exception->getMessage(),
            ]);

            return $this->errorResponse('document_render_failed', 'The document could not be generated.', 500);
        }

        [$bytes, $mimeType] = $this->extract($result);

        if ($bytes === '') {
            return $this->errorResponse('document_unavailable', 'The document could not be generated.', 422);
        }

        return $this->encode($order, $document, $fileName, $bytes, $mimeType);
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function extract(mixed $result): array
    {
        if ($result instanceof BinaryFileResponse) {
            $path = $result->getFile()->getPathname();

            return [$path !== '' && is_file($path) ? (string) file_get_contents($path) : '', 'application/pdf'];
        }

        if ($result instanceof Response) {
            $content = $result->getContent();
            $type = (string) $result->headers->get('Content-Type', 'application/pdf');

            return [is_string($content) ? $content : '', $type];
        }

        if (is_string($result) && $result !== '') {
            return [is_file($result) ? (string) file_get_contents($result) : $result, 'application/pdf'];
        }

        return ['', 'application/pdf'];
    }

    protected function encode(Order $order, string $document, string $fileName, string $bytes, string $mimeType): JsonResponse
    {
        $size = strlen($bytes);

        if ($size > self::MAX_BYTES) {
            return $this->errorResponse(
                'document_too_large',
                sprintf('The document is %d bytes, above the %d byte limit.', $size, self::MAX_BYTES),
                422,
                ['order_id' => (int) $order->getKey(), 'size' => $size]
            );
        }

        return $this->dataResponse([
            'order_id' => (int) $order->getKey(),
            'document' => $document,
            'file_name' => $fileName,
            'mime_type' => $mimeType,
            'size' => $size,
            'encoding' => 'base64',
            'content' => base64_encode($bytes),
        ]);
    }
}
