<?php

use Botble\Base\Facades\AdminHelper;
use Illuminate\Support\Facades\Route;
use Vendora\Auction\Http\Controllers\AuctionController;
use Vendora\Auction\Http\Controllers\AuctionBidController;

AdminHelper::registerRoutes(function () {
    Route::group(['prefix' => 'auctions', 'as' => 'auction.'], function () {
        Route::resource('', AuctionController::class)->parameters(['' => 'auction']);

        Route::group(['prefix' => 'bids', 'as' => 'bids.'], function () {
            Route::get('/', [AuctionBidController::class, 'index'])->name('index');
        });
    });
});
