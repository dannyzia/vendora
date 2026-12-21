<?php

use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => 'api/bd-sms',
    'middleware' => ['api'],
    'namespace' => 'Ashikul\\BdSmsGateway\\Http\\Controllers',
], function (): void {
    Route::post('otp/request', 'OtpApiController@request')->name('bd-sms.api.otp.request');
    Route::post('otp/verify', 'OtpApiController@verify')->name('bd-sms.api.otp.verify');
    Route::post('webhooks/{gateway}', 'WebhookController@handle')->name('bd-sms.api.webhooks');
});
