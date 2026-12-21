<?php

namespace Botble\InvoicePayment\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\InvoicePayment\Repositories\Interfaces\InvoiceInterface;
use Illuminate\Http\Request;

class PaymentController extends BaseController
{
    protected InvoiceInterface $invoiceRepository;

    public function __construct(InvoiceInterface $invoiceRepository)
    {
        $this->invoiceRepository = $invoiceRepository;
    }

    public function pay($code, Request $request)
    {
        $invoice = $this->invoiceRepository->getModel()
            ->where('payment_code', $code)
            ->where('status', 'pending')
            ->with(['customer'])
            ->firstOrFail();
            
        // Load currency if ecommerce module exists
        if (class_exists('\Botble\Ecommerce\Models\Currency') && $invoice->currency_id) {
            $invoice->load('currency');
        }

        // Get payment gateway settings
        $gateway = $invoice->payment_provider_id;
        
        // If payment button is clicked, process payment
        if ($request->has('process_payment') && $gateway) {
            do_action('invoice-payment.process', $invoice, $request);
            return; // Gateway will handle the redirect
        }

        // Get gateway name for display
        $gatewayService = app(\Botble\InvoicePayment\Services\PaymentGatewayService::class);
        $gatewayName = $gateway ? $gatewayService->getGatewayName($gateway) : null;

        // Get company info
        $companyInfo = \Botble\InvoicePayment\Models\CompanyInfo::getLatest();

        return view('plugins/invoice-payment::pay', compact('invoice', 'gateway', 'gatewayName', 'companyInfo'));
    }

    public function success()
    {
        return view('plugins/invoice-payment::success');
    }

    public function error()
    {
        return view('plugins/invoice-payment::error');
    }

    public function callback($gateway, Request $request)
    {
        // Gateway'e göre callback işlemi
        // Bu işlem gateway modüllerinde yapılacak
        $invoiceId = $request->input('oid') ?? $request->input('invoice_id');

        if ($invoiceId) {
            $invoice = $this->invoiceRepository->getModel()->find($invoiceId);

            if (!$invoice) {
                return redirect()->route('invoice-payment.error');
            }

            // Gateway callback'ini işle
            $result = apply_filters("invoice-payment.callback.{$gateway}", null, $invoice, $request);

            if ($result) {
                return $result;
            }

            // Fallback: Payment işlemini kaydet
            if (defined('PAYMENT_ACTION_PAYMENT_PROCESSED')) {
                do_action(PAYMENT_ACTION_PAYMENT_PROCESSED, [
                    'amount' => $invoice->amount,
                    'currency' => ($invoice->currency && $invoice->currency->title) ? $invoice->currency->title : 'TRY',
                    'charge_id' => $request->input('TransId') ?? $request->input('transaction_id', uniqid()),
                    'payment_channel' => $gateway,
                    'status' => class_exists('\Botble\Payment\Enums\PaymentStatusEnum') ? \Botble\Payment\Enums\PaymentStatusEnum::COMPLETED : 'completed',
                    'customer_id' => $invoice->customer_id,
                    'customer_type' => $invoice->customer_type,
                    'order_id' => $invoice->id,
                ], $request);
            }

            $invoice->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);

            return redirect()->route('invoice-payment.success');
        }

        return redirect()->route('invoice-payment.error');
    }
}

