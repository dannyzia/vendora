<?php

namespace Botble\InvoicePayment\Models;

use Botble\Base\Models\BaseModel;
use Botble\ACL\Models\User;

class Invoice extends BaseModel
{
    protected $table = 'invoices';

    protected $fillable = [
        'invoice_number',
        'invoice_date',
        'due_date',
        'user_id',
        'customer_id',
        'customer_type',
        'amount',
        'title',
        'description',
        'notes',
        'payment_code',
        'status',
        'paid_at',
        'payment_provider_id',
        'currency_id',
        'metadata',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'paid_at' => 'datetime',
        'amount' => 'decimal:2',
        'metadata' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function customer()
    {
        return $this->morphTo('customer');
    }

    public function currency()
    {
        // Always return a relationship, even if Currency class doesn't exist
        // This prevents eager loading errors
        if (class_exists('\Botble\Ecommerce\Models\Currency')) {
            return $this->belongsTo(\Botble\Ecommerce\Models\Currency::class, 'currency_id');
        }
        
        // Return a dummy relationship that will never match anything
        // This prevents errors when eager loading
        return $this->belongsTo(User::class, 'currency_id')
            ->whereRaw('1 = 0'); // This ensures no results are returned
    }
    
    public function getCurrencySymbolAttribute()
    {
        if ($this->currency) {
            return $this->currency->symbol ?? '₺';
        }
        
        return '₺';
    }

    public function getPaymentUrlAttribute()
    {
        return route('invoice-payment.pay', ['code' => $this->payment_code]);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}

