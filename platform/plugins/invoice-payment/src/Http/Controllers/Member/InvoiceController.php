<?php

namespace Botble\InvoicePayment\Http\Controllers\Member;

use Botble\Base\Http\Controllers\BaseController;
use Botble\InvoicePayment\Models\Invoice;
use Botble\InvoicePayment\Repositories\Interfaces\InvoiceInterface;
use Illuminate\Http\Request;

class InvoiceController extends BaseController
{
    protected InvoiceInterface $invoiceRepository;

    public function __construct(InvoiceInterface $invoiceRepository)
    {
        $this->invoiceRepository = $invoiceRepository;
    }

    public function index(Request $request)
    {
        $user = auth('member')->user();
        
        if (!$user) {
            return redirect()->route('public.member.login');
        }

        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.my_invoices'));

        $query = $this->invoiceRepository->getModel()
            ->where(function ($q) use ($user) {
                $q->where('customer_type', get_class($user))
                  ->where('customer_id', $user->id);
            })
            ->when($request->input('search'), function ($query, $search) {
                return $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('invoice_number', 'like', "%{$search}%");
                });
            })
            ->when($request->input('status'), function ($query, $status) {
                return $query->where('status', $status);
            })
            ->orderBy('created_at', 'desc');

        $invoices = $query->paginate(20);

        return view('plugins/invoice-payment::member.index', compact('invoices'));
    }

    public function show($id)
    {
        $user = auth('member')->user();
        
        if (!$user) {
            return redirect()->route('public.member.login');
        }

        $invoice = $this->invoiceRepository->getModel()
            ->where('id', $id)
            ->where('customer_type', get_class($user))
            ->where('customer_id', $user->id)
            ->firstOrFail();

        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.invoice') . ' #' . $invoice->invoice_number);

        // Load currency if exists
        if (class_exists('\Botble\Ecommerce\Models\Currency') && $invoice->currency_id) {
            $invoice->load('currency');
        }

        return view('plugins/invoice-payment::member.show', compact('invoice'));
    }

    public function pay($id, Request $request)
    {
        $user = auth('member')->user();
        
        if (!$user) {
            return redirect()->route('public.member.login');
        }

        $invoice = $this->invoiceRepository->getModel()
            ->where('id', $id)
            ->where('customer_type', get_class($user))
            ->where('customer_id', $user->id)
            ->where('status', 'pending')
            ->firstOrFail();

        // Redirect to payment page
        return redirect()->route('invoice-payment.pay', ['code' => $invoice->payment_code]);
    }
}


