<?php

namespace Botble\InvoicePayment\Repositories\Eloquent;

use Botble\InvoicePayment\Models\Invoice;
use Botble\InvoicePayment\Repositories\Interfaces\InvoiceInterface;
use Botble\Support\Repositories\Eloquent\RepositoriesAbstract;

class InvoiceRepository extends RepositoriesAbstract implements InvoiceInterface
{
    public function __construct(Invoice $model)
    {
        parent::__construct($model);
    }
}

