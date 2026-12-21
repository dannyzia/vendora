<?php

namespace Botble\InvoicePayment\Models;

use Botble\Base\Models\BaseModel;

class CompanyInfo extends BaseModel
{
    protected $table = 'company_info';

    protected $fillable = [
        'company_name',
        'company_address',
        'company_phone',
        'company_email',
        'company_website',
        'tax_office',
        'tax_number',
        'company_logo',
        'bank_name',
        'bank_account',
        'iban',
    ];

    public static function getLatest(): ?self
    {
        return static::orderBy('updated_at', 'desc')
            ->orderBy('id', 'desc')
            ->first();
    }
}


