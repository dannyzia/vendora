<?php

use Illuminate\Support\Facades\Route;
use Vendora\Auction\Http\Controllers\API\AuctionAPIController;

Route::group([
    'prefix' => 'api/v1/auctions',
    'as' => 'api.auction.',
    'middleware' => ['api'],
], function () {
    Route::get('/', [AuctionAPIController::class, 'index'])->name('index');
    Route::get('/ending-soon', [AuctionAPIController::class, 'endingSoon'])->name('ending-soon');
    Route::get('/featured', [AuctionAPIController::class, 'featured'])->name('featured');
    Route::get('/{id}', [AuctionAPIController::class, 'show'])->name('show');
    Route::get('/{id}/bids', [AuctionAPIController::class, 'getBids'])->name('bids');

    Route::middleware(['auth:sanctum'])->group(function () {
        Route::post('/{id}/bid', [AuctionAPIController::class, 'placeBid'])->name('bid');
        Route::post('/{id}/watch', [AuctionAPIController::class, 'watch'])->name('watch');
        Route::delete('/{id}/watch', [AuctionAPIController::class, 'unwatch'])->name('unwatch');
        Route::post('/{id}/question', [AuctionAPIController::class, 'askQuestion'])->name('question');
    });
});

// Public frontend routes
Route::group([
    'prefix' => 'auctions',
    'as' => 'public.auction.',
    'middleware' => ['web'],
], function () {
    Route::get('/', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'index'])->name('index');
    Route::get('/create', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'create'])->name('create');
    Route::post('/store', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'store'])->name('store');
    Route::get('/my-auctions', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'myAuctions'])->name('my-auctions');
    Route::get('/my-bids', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'myBids'])->name('my-bids');
    Route::get('/won', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'wonAuctions'])->name('won');
    Route::get('/{slug}', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'show'])->name('show');
    Route::post('/{slug}/bid', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'placeBid'])->name('bid');
});

// Alias route
Route::get('/auctions', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'index'])->name('public.auctions');

// Also support singular '/auction' URLs so both paths work
Route::group([
    'prefix' => 'auction',
    'middleware' => ['web'],
], function () {
    Route::get('/', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'index']);
    Route::get('/create', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'create']);
    Route::post('/store', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'store']);
    Route::get('/my-auctions', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'myAuctions']);
    Route::get('/my-bids', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'myBids']);
    Route::get('/won', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'wonAuctions']);
    Route::get('/{slug}', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'show']);
    Route::post('/{slug}/bid', [\Vendora\Auction\Http\Controllers\Fronts\PublicAuctionController::class, 'placeBid']);
});
