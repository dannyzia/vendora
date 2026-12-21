<?php

namespace Botble\InvoicePayment\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\DashboardMenuItem;
use Botble\Base\Supports\ServiceProvider;
use Botble\InvoicePayment\Models\Invoice;

class HookServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Menü item'larına sayı ekle
        add_filter(BASE_FILTER_APPEND_MENU_NAME, function (string|null|int $number, string $menuId) {
            if ($menuId === 'cms-plugins-invoice-payment-list') {
                $pendingCount = Invoice::where('status', 'pending')->count();
                if ($pendingCount > 0) {
                    return ($number ?? '') . ' <span class="badge bg-warning">' . $pendingCount . '</span>';
                }
            }

            return $number;
        }, 120, 2);

        add_filter(BASE_FILTER_MENU_ITEMS_COUNT, function (array $data = []) {
            $data[] = [
                'key' => 'pending-invoices',
                'value' => Invoice::where('status', 'pending')->count(),
            ];

            return $data;
        }, 120);

    }
}

