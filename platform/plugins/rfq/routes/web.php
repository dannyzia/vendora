<?php

use Botble\Base\Facades\AdminHelper;
use Botble\Rfq\Http\Controllers\Fronts\PublicRfqController;
use Botble\Rfq\Http\Controllers\Fronts\RfqExcelController;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\Route;

AdminHelper::registerRoutes(function () {
    Route::group(['prefix' => 'rfq', 'as' => 'rfq.'], function () {
        Route::get('/', function () {
            return view('plugins/rfq::admin.index');
        })->name('index');

        Route::group(['prefix' => 'quotes', 'as' => 'quotes.'], function () {
            Route::get('/', function () {
                return view('plugins/rfq::admin.quotes');
            })->name('index');
        });
    });

    Route::group(['prefix' => 'settings'], function () {
        Route::group(['prefix' => 'rfq', 'as' => 'rfq.settings', 'permission' => 'rfq.settings'], function () {
            Route::get('/', [
                'uses' => 'Botble\Rfq\Http\Controllers\Settings\RfqSettingController@edit',
            ]);

            Route::put('/', [
                'as' => '.update',
                'uses' => 'Botble\Rfq\Http\Controllers\Settings\RfqSettingController@update',
            ]);
        });
    });
});

// Public RFQ routes - Register via Theme to avoid conflicts with admin routes
if (defined('THEME_MODULE_SCREEN_NAME')) {
    Theme::registerRoutes(function () {
        Route::group(['prefix' => 'rfq', 'as' => 'public.rfq.'], function () {
            // Template download (no auth needed)
            Route::get('template/download', [RfqExcelController::class, 'downloadTemplate'])->name('template');

            // Public listing - explicitly name it to ensure it's registered
            Route::get('/', [PublicRfqController::class, 'index'])->name('index');

            // Show RFQ details (public, but check auth in controller for draft RFQs)
            Route::get('/{referenceNumber}', [PublicRfqController::class, 'show'])
                ->name('show')
                ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

            // Authenticated routes
            Route::middleware(['customer'])->group(function () {
                // Standard RFQ creation
                Route::get('create/form', [PublicRfqController::class, 'create'])->name('create');
                Route::post('create/form', [PublicRfqController::class, 'store'])->name('store');

                // Excel Upload flow
                Route::get('create/upload', [RfqExcelController::class, 'uploadForm'])->name('upload');
                Route::post('create/preview', [RfqExcelController::class, 'preview'])->name('preview');
                Route::post('create/store', [RfqExcelController::class, 'store'])->name('store.excel');

                // Edit RFQ
                Route::get('/{referenceNumber}/edit', [PublicRfqController::class, 'edit'])
                    ->name('edit')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::put('/{referenceNumber}', [PublicRfqController::class, 'update'])
                    ->name('update')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Publish/Close
                Route::post('/{referenceNumber}/publish', [PublicRfqController::class, 'publish'])
                    ->name('publish')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::post('/{referenceNumber}/close', [PublicRfqController::class, 'closeRfq'])
                    ->name('close')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Award quote
                Route::post('/{referenceNumber}/award/{quoteId}', [PublicRfqController::class, 'awardQuote'])
                    ->name('award')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Export
                Route::get('/{referenceNumber}/export/items', [RfqExcelController::class, 'exportItems'])
                    ->name('export.items')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::get('/{referenceNumber}/export/comparison', [RfqExcelController::class, 'exportComparison'])
                    ->name('export.comparison')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Item management
                Route::post('/{referenceNumber}/items/bulk-approve', [RfqExcelController::class, 'bulkApprove'])
                    ->name('items.bulk-approve')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::post('/{referenceNumber}/items/bulk-reject', [RfqExcelController::class, 'bulkReject'])
                    ->name('items.bulk-reject')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::put('/items/{itemId}', [RfqExcelController::class, 'updateItem'])->name('items.update');
                Route::delete('/items/{itemId}', [RfqExcelController::class, 'deleteItem'])->name('items.delete');

                // Quote submission (for vendors)
                Route::post('/{referenceNumber}/quote', [PublicRfqController::class, 'submitQuote'])
                    ->name('quote.submit')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::put('/{referenceNumber}/quote/{quoteId}', [PublicRfqController::class, 'updateQuote'])
                    ->name('quote.update')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Messages
                Route::post('/{referenceNumber}/message', [PublicRfqController::class, 'sendMessage'])
                    ->name('message.send')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Compare quotes
                Route::get('/{referenceNumber}/compare', [PublicRfqController::class, 'compareQuotes'])
                    ->name('compare')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Shortlist / Reject quotes
                Route::post('/{referenceNumber}/shortlist/{quoteId}', [PublicRfqController::class, 'shortlistQuote'])
                    ->name('shortlist')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');
                Route::post('/{referenceNumber}/reject/{quoteId}', [PublicRfqController::class, 'rejectQuote'])
                    ->name('reject-quote')
                    ->where('referenceNumber', 'RFQ-[A-Z0-9]+');

                // Dashboard routes
                Route::get('/my/rfqs', [PublicRfqController::class, 'myRfqs'])->name('my.rfqs');
                Route::get('/my/quotes', [PublicRfqController::class, 'myQuotes'])->name('my.quotes');
                Route::get('/opportunities', [PublicRfqController::class, 'opportunities'])->name('opportunities');
            });
        });

        // Alias routes (for backwards compatibility)
        Route::get('/rfq/my-rfqs', [PublicRfqController::class, 'myRfqs'])->name('public.rfq.my-rfqs')->middleware('customer');
        Route::get('/rfq/my-quotes', [PublicRfqController::class, 'myQuotes'])->name('public.rfq.my-quotes')->middleware('customer');

        // Public RFQ listing route alias
        Route::get('/rfqs', [PublicRfqController::class, 'index'])->name('public.rfqs');
    });
}
