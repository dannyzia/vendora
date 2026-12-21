<?php

use Botble\InvoicePayment\Http\Controllers\InvoiceController;
use Botble\InvoicePayment\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->prefix('admin/invoices')->name('invoice-payment.')->group(function () {
    Route::get('/dashboard', [\Botble\InvoicePayment\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/', [InvoiceController::class, 'index'])->name('index');
    Route::get('/create', [InvoiceController::class, 'create'])->name('create');
    Route::post('/store', [InvoiceController::class, 'store'])->name('store');
    
    // Settings - {id} route'undan önce olmalı
    Route::get('/settings', [\Botble\InvoicePayment\Http\Controllers\Settings\PaymentGatewaySettingsController::class, 'index'])->name('settings');
    Route::post('/settings', [\Botble\InvoicePayment\Http\Controllers\Settings\PaymentGatewaySettingsController::class, 'update'])->name('settings.update');
    
    // Company Settings
    Route::get('/company-settings', [\Botble\InvoicePayment\Http\Controllers\CompanyInfoController::class, 'index'])->name('company-settings');
    Route::post('/company-settings', [\Botble\InvoicePayment\Http\Controllers\CompanyInfoController::class, 'update'])->name('company-settings.update');
    
    Route::get('/{id}/edit', [InvoiceController::class, 'edit'])->name('edit');
    Route::put('/{id}', [InvoiceController::class, 'update'])->name('update');
    Route::delete('/{id}', [InvoiceController::class, 'destroy'])->name('destroy');
    Route::get('/{id}', [InvoiceController::class, 'show'])->name('show');
    Route::post('/{id}/send-link', [InvoiceController::class, 'sendLink'])->name('send-link');
});

// Member panel routes
Route::middleware(['web', 'core', 'member'])->prefix('account/invoices')->name('public.member.invoices.')->group(function () {
    Route::get('/', [\Botble\InvoicePayment\Http\Controllers\Member\InvoiceController::class, 'index'])->name('index');
    Route::get('/{id}', [\Botble\InvoicePayment\Http\Controllers\Member\InvoiceController::class, 'show'])->name('show');
    Route::post('/{id}/pay', [\Botble\InvoicePayment\Http\Controllers\Member\InvoiceController::class, 'pay'])->name('pay');
});

// Public payment routes
Route::middleware(['web'])->prefix('invoice-payment')->name('invoice-payment.')->group(function () {
    Route::match(['get', 'post'], '/pay/{code}', [PaymentController::class, 'pay'])->name('pay');
    Route::get('/success', [PaymentController::class, 'success'])->name('success');
    Route::get('/error', [PaymentController::class, 'error'])->name('error');
    Route::match(['get', 'post'], '/callback/{gateway}', [PaymentController::class, 'callback'])->name('callback');
});

