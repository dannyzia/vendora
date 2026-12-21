<?php

namespace Botble\InvoicePayment\Services;

use Botble\InvoicePayment\Models\Invoice;
use Botble\InvoicePayment\Repositories\Interfaces\InvoiceInterface;
use Illuminate\Support\Str;

class InvoiceService
{
    protected InvoiceInterface $invoiceRepository;

    public function __construct(InvoiceInterface $invoiceRepository)
    {
        $this->invoiceRepository = $invoiceRepository;
    }

    public function create(array $data): Invoice
    {
        $data['user_id'] = auth()->id();
        $data['invoice_number'] = $this->generateInvoiceNumber();
        $data['payment_code'] = $this->generatePaymentCode();

        if (!isset($data['invoice_date'])) {
            $data['invoice_date'] = now();
        }

        if (!isset($data['due_date'])) {
            $data['due_date'] = now()->addDays(30);
        }

        // Ensure customer_type is set and valid
        if (empty($data['customer_type']) || !class_exists($data['customer_type'])) {
            $data['customer_type'] = \Botble\ACL\Models\User::class;
        }

        // Ensure customer_id is set
        if (empty($data['customer_id'])) {
            throw new \InvalidArgumentException('Customer ID is required');
        }

        return $this->invoiceRepository->create($data);
    }

    public function update(Invoice $invoice, array $data): Invoice
    {
        // Parse customer_id and customer_type if they come in format "id:type"
        if (isset($data['customer_id']) && is_string($data['customer_id']) && str_contains($data['customer_id'], ':')) {
            [$customerId, $customerType] = explode(':', $data['customer_id'], 2);
            $data['customer_id'] = $customerId;
            $data['customer_type'] = $customerType;
        }

        // Ensure customer_type is set and valid
        if (isset($data['customer_id']) && (!isset($data['customer_type']) || empty($data['customer_type']) || !class_exists($data['customer_type']))) {
            // Try to get customer_type from existing invoice or default to User
            if ($invoice->customer_type && class_exists($invoice->customer_type)) {
                $data['customer_type'] = $invoice->customer_type;
            } else {
                $data['customer_type'] = \Botble\ACL\Models\User::class;
            }
        }

        // Update using condition array
        $this->invoiceRepository->update(['id' => $invoice->id], $data);
        
        // Return updated invoice
        return $invoice->fresh();
    }

    protected function generateInvoiceNumber(): string
    {
        $year = now()->year;
        $lastInvoice = Invoice::whereYear('created_at', $year)
            ->orderBy('id', 'desc')
            ->first();

        $number = $lastInvoice ? ((int) substr($lastInvoice->invoice_number, -6)) + 1 : 1;

        return sprintf('INV-%s-%06d', $year, $number);
    }

    protected function generatePaymentCode(): string
    {
        do {
            $code = Str::random(16);
        } while (Invoice::where('payment_code', $code)->exists());

        return $code;
    }
}

