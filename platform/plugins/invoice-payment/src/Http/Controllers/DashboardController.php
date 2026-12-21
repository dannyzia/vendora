<?php

namespace Botble\InvoicePayment\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\InvoicePayment\Models\Invoice;
use Illuminate\Http\Request;

class DashboardController extends BaseController
{
    public function index()
    {
        page_title()->setTitle(trans('plugins/invoice-payment::invoice-payment.dashboard'));

        // Bu ayın istatistikleri
        $thisMonth = now()->startOfMonth();
        $thisMonthEnd = now()->endOfMonth();
        
        $stats = [
            'thisMonth' => [
                'total_invoices' => Invoice::whereBetween('created_at', [$thisMonth, $thisMonthEnd])->count(),
                'total_revenue' => Invoice::whereBetween('created_at', [$thisMonth, $thisMonthEnd])
                    ->where('status', 'paid')
                    ->sum('amount'),
                'pending_amount' => Invoice::whereBetween('created_at', [$thisMonth, $thisMonthEnd])
                    ->where('status', 'pending')
                    ->sum('amount'),
                'paid_invoices' => Invoice::whereBetween('created_at', [$thisMonth, $thisMonthEnd])
                    ->where('status', 'paid')
                    ->count(),
            ],
            'overall' => [
                'total_invoices' => Invoice::count(),
                'total_revenue' => Invoice::where('status', 'paid')->sum('amount'),
                'pending_amount' => Invoice::where('status', 'pending')->sum('amount'),
                'paid_invoices' => Invoice::where('status', 'paid')->count(),
            ],
        ];

        // Ortalama fatura tutarı
        $stats['thisMonth']['avg_invoice'] = $stats['thisMonth']['paid_invoices'] > 0 
            ? $stats['thisMonth']['total_revenue'] / $stats['thisMonth']['paid_invoices'] 
            : 0;

        // Son 12 ayın performansı
        $monthlyReport = [];
        for ($i = 11; $i >= 0; $i--) {
            $monthStart = now()->subMonths($i)->startOfMonth();
            $monthEnd = now()->subMonths($i)->endOfMonth();
            
            $monthlyReport[] = [
                'month' => $monthStart->format('Y-m'),
                'total_invoices' => Invoice::whereBetween('created_at', [$monthStart, $monthEnd])->count(),
                'revenue' => Invoice::whereBetween('created_at', [$monthStart, $monthEnd])
                    ->where('status', 'paid')
                    ->sum('amount'),
                'pending' => Invoice::whereBetween('created_at', [$monthStart, $monthEnd])
                    ->where('status', 'pending')
                    ->sum('amount'),
            ];
        }

        // Son faturalar
        $recentInvoices = Invoice::with(['user'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();
        
        // Load customer relationships after query to avoid morphTo eager loading issues
        $recentInvoices->each(function ($invoice) {
            if (!empty($invoice->customer_type) && class_exists($invoice->customer_type)) {
                $invoice->load('customer');
            }
        });

        return view('plugins/invoice-payment::dashboard', compact('stats', 'monthlyReport', 'recentInvoices'));
    }
}

