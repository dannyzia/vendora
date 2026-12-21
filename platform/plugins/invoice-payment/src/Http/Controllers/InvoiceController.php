<?php

namespace Botble\InvoicePayment\Http\Controllers;

use Botble\ACL\Models\User;
use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\InvoicePayment\Http\Requests\InvoiceRequest;
use Botble\InvoicePayment\Repositories\Interfaces\InvoiceInterface;
use Botble\InvoicePayment\Services\InvoiceService;
use Botble\InvoicePayment\Services\PaymentGatewayService;
use Illuminate\Http\Request;

class InvoiceController extends BaseController
{
    protected InvoiceInterface $invoiceRepository;

    protected InvoiceService $invoiceService;

    protected PaymentGatewayService $gatewayService;

    public function __construct(
        InvoiceInterface $invoiceRepository,
        InvoiceService $invoiceService,
        PaymentGatewayService $gatewayService
    ) {
        $this->invoiceRepository = $invoiceRepository;
        $this->invoiceService = $invoiceService;
        $this->gatewayService = $gatewayService;
    }

    public function index(Request $request)
    {
        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.name'));

        $with = ['user'];
        
        // Only eager load currency if the class exists
        if (class_exists('\Botble\Ecommerce\Models\Currency')) {
            $with[] = 'currency';
        }

        $query = $this->invoiceRepository->getModel()
            ->with($with)
            ->when($request->input('search'), function ($query, $search) {
                return $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                      ->orWhere('invoice_number', 'like', "%{$search}%");
                });
            })
            ->when($request->input('status'), function ($query, $status) {
                return $query->where('status', $status);
            })
            ->when($request->input('date_from'), function ($query, $date) {
                return $query->whereDate('created_at', '>=', $date);
            })
            ->when($request->input('date_to'), function ($query, $date) {
                return $query->whereDate('created_at', '<=', $date);
            })
            ->orderBy('created_at', 'desc');

        $invoices = $query->paginate(20);
        
        // Load customer relationships after pagination to avoid morphTo eager loading issues
        $invoices->getCollection()->each(function ($invoice) {
            if (!empty($invoice->customer_type) && class_exists($invoice->customer_type)) {
                $invoice->load('customer');
            }
        });

        return view('plugins/invoice-payment::index', compact('invoices'));
    }

    public function create()
    {
        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.create'));

        $currencies = [];
        if (class_exists('\Botble\Ecommerce\Models\Currency')) {
            $currencies = \Botble\Ecommerce\Models\Currency::where('status', 'published')->get();
        }
        
        // Get all users (admins)
        $adminUsers = User::query()->get()->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name ?: $user->email,
                'email' => $user->email,
                'type' => 'Botble\ACL\Models\User',
                'type_label' => 'Admin',
            ];
        });
        
        // Get all members if member plugin is active
        $members = collect([]);
        if (is_plugin_active('member') && class_exists('\Botble\Member\Models\Member')) {
            $members = \Botble\Member\Models\Member::query()->get()->map(function ($member) {
                return [
                    'id' => $member->id,
                    'name' => $member->name ?: $member->email,
                    'email' => $member->email,
                    'type' => 'Botble\Member\Models\Member',
                    'type_label' => 'Member',
                ];
            });
        }
        
        // Combine all customers
        $customers = $adminUsers->merge($members)->sortBy('name')->values();
        
        $gateways = $this->gatewayService->getActiveGateways();

        return view('plugins/invoice-payment::create', compact('currencies', 'customers', 'gateways'));
    }

    public function store(InvoiceRequest $request, BaseHttpResponse $response)
    {
        $invoice = $this->invoiceService->create($request->validated());

        return $response
            ->setMessage(trans('core/base::notices.create_success_message'))
            ->setNextUrl(route('invoice-payment.index'));
    }

    public function show($id)
    {
        $invoice = $this->invoiceRepository->findOrFail($id);

        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.show', ['number' => $invoice->invoice_number]));

        return view('plugins/invoice-payment::show', compact('invoice'));
    }

    public function edit($id)
    {
        $invoice = $this->invoiceRepository->findOrFail($id);

        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.edit', ['number' => $invoice->invoice_number]));

        $currencies = [];
        if (class_exists('\Botble\Ecommerce\Models\Currency')) {
            $currencies = \Botble\Ecommerce\Models\Currency::where('status', 'published')->get();
        }
        
        // Get all users (admins)
        $adminUsers = User::query()->get()->map(function ($user) {
            return [
                'id' => $user->id,
                'name' => $user->name ?: $user->email,
                'email' => $user->email,
                'type' => 'Botble\ACL\Models\User',
                'type_label' => 'Admin',
            ];
        });
        
        // Get all members if member plugin is active
        $members = collect([]);
        if (is_plugin_active('member') && class_exists('\Botble\Member\Models\Member')) {
            $members = \Botble\Member\Models\Member::query()->get()->map(function ($member) {
                return [
                    'id' => $member->id,
                    'name' => $member->name ?: $member->email,
                    'email' => $member->email,
                    'type' => 'Botble\Member\Models\Member',
                    'type_label' => 'Member',
                ];
            });
        }
        
        // Combine all customers
        $customers = $adminUsers->merge($members)->sortBy('name')->values();
        
        $gateways = $this->gatewayService->getActiveGateways();

        return view('plugins/invoice-payment::edit', compact('invoice', 'currencies', 'customers', 'gateways'));
    }

    public function update($id, InvoiceRequest $request, BaseHttpResponse $response)
    {
        $invoice = $this->invoiceRepository->findOrFail($id);

        $this->invoiceService->update($invoice, $request->validated());

        return $response
            ->setMessage(trans('core/base::notices.update_success_message'))
            ->setNextUrl(route('invoice-payment.index'));
    }

    public function destroy($id, BaseHttpResponse $response)
    {
        $invoice = $this->invoiceRepository->findOrFail($id);

        $this->invoiceRepository->delete($invoice);

        return $response->setMessage(trans('core/base::notices.delete_success_message'));
    }

    public function sendLink($id, BaseHttpResponse $response)
    {
        $invoice = $this->invoiceRepository->findOrFail($id);

        // TODO: Email gönderme işlemi

        return $response->setMessage(trans('plugins/invoice-payment::invoice-payment.link_sent'));
    }
}

