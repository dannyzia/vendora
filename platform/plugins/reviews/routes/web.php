<?php

use Illuminate\Support\Facades\Route;


use Botble\Base\Facades\BaseHelper;

Route::group(['namespace' => 'Botble\Reviews\Http\Controllers', 'middleware' => ['web', 'core']], function () {

    // Public Routes
    Route::post('reviews/post', [
        'as' => 'public.reviews.post',
        'uses' => 'PublicController@postReview',
    ]);

    // Admin Routes
    Route::group(['prefix' => BaseHelper::getAdminPrefix(), 'middleware' => 'auth'], function () {
        Route::group(['prefix' => 'reviews', 'as' => 'reviews.'], function () {
            Route::resource('', 'ReviewController')->parameters(['' => 'review']);
            Route::get('{review}/approve', [
                'as' => 'approve',
                'uses' => 'ReviewController@approve',
            ]);
            Route::get('{review}/reject', [
                'as' => 'reject',
                'uses' => 'ReviewController@reject',
            ]);
        });
    });
});
