<?php

use Illuminate\Support\Facades\Route;
use Botble\Rfq\Http\Controllers\Fronts\PublicRfqController;

// Public frontend routes
Route::group([
    'prefix' => 'rfq',
    'as' => 'public.rfq.',
    'middleware' => ['web'],
], function () {
    Route::get('/', [PublicRfqController::class, 'index'])->name('index');
    Route::get('/create', [PublicRfqController::class, 'create'])->name('create');
    Route::post('/store', [PublicRfqController::class, 'store'])->name('store');
    
    // Buyer routes
    Route::get('/my-rfqs', [PublicRfqController::class, 'myRfqs'])->name('my-rfqs');
    
    // Vendor routes
    Route::get('/opportunities', [PublicRfqController::class, 'vendorRfqs'])->name('opportunities');
    Route::get('/my-quotes', [PublicRfqController::class, 'myQuotes'])->name('my-quotes');
    
    // RFQ detail routes
    Route::get('/{referenceNumber}', [PublicRfqController::class, 'show'])->name('show');
    Route::get('/{referenceNumber}/edit', [PublicRfqController::class, 'edit'])->name('edit');
    Route::put('/{referenceNumber}', [PublicRfqController::class, 'update'])->name('update');
    Route::post('/{referenceNumber}/publish', [PublicRfqController::class, 'publish'])->name('publish');
    Route::post('/{referenceNumber}/quote', [PublicRfqController::class, 'submitQuote'])->name('submit-quote');
    Route::get('/{referenceNumber}/compare', [PublicRfqController::class, 'compareQuotes'])->name('compare');
    Route::post('/{referenceNumber}/award/{quoteId}', [PublicRfqController::class, 'awardQuote'])->name('award');
});

// Alias route
Route::get('/rfq', [PublicRfqController::class, 'index'])->name('public.rfqs');
