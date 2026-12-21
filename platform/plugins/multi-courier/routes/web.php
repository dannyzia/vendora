<?php

use Ashikul\MultiCourier\Http\Controllers\CourierController;
use Ashikul\MultiCourier\Http\Controllers\LicenseController;
use Ashikul\MultiCourier\Http\Controllers\PublicTrackingController;
use Ashikul\MultiCourier\Http\Controllers\SettingsController;
use Botble\Base\Facades\BaseHelper;
use Ashikul\MultiCourier\Http\Middleware\EnsurePluginUnlocked;
use Illuminate\Support\Facades\Route;

Route::group(['middleware' => ['web', 'core']], function (): void {

    Route::post('multi-courier/public-tracking', [PublicTrackingController::class, 'lookup'])
        ->name('multi-courier.public-tracking')
        ->middleware(['throttle:30,1', EnsurePluginUnlocked::class]);

    Route::group([
        'prefix' => BaseHelper::getAdminPrefix() . '/multi-courier',
        'middleware' => 'auth',
    ], function (): void {
        Route::get('license', [LicenseController::class, 'index'])->name('multi-courier.license')->permission('multi-courier.index');
        Route::post('license/activate', [LicenseController::class, 'activate'])->name('multi-courier.license.activate')->permission('multi-courier.index');
        Route::post('license/deactivate', [LicenseController::class, 'deactivate'])->name('multi-courier.license.deactivate')->permission('multi-courier.index');
        Route::post('license/refresh', [LicenseController::class, 'refresh'])->name('multi-courier.license.refresh')->permission('multi-courier.index');

        Route::middleware(EnsurePluginUnlocked::class)->group(function (): void {
        Route::get('/', [SettingsController::class, 'dashboard'])->name('multi-courier.dashboard')->permission('multi-courier.index');
        Route::get('page/{section}', [SettingsController::class, 'page'])
            ->whereIn('section', ['steadfast', 'pathao', 'carrybee', 'paperfly', 'redx', 'bd-courier', 'settings'])
            ->name('multi-courier.page')->permission('multi-courier.settings');
        Route::post('settings/{section}', [SettingsController::class, 'updateSection'])
            ->whereIn('section', ['steadfast', 'pathao', 'carrybee', 'paperfly', 'redx', 'bd-courier', 'general'])
            ->name('multi-courier.settings.section')->permission('multi-courier.settings');
        Route::post('settings', [SettingsController::class, 'updateLegacy'])->name('multi-courier.settings.update')->permission('multi-courier.settings');
        Route::post('settings/pathao/test', [SettingsController::class, 'testPathao'])->name('multi-courier.settings.pathao.test')->permission('multi-courier.settings');
        Route::post('settings/carrybee/test', [SettingsController::class, 'testCarrybee'])->name('multi-courier.settings.carrybee.test')->permission('multi-courier.settings');
        Route::get('order-sidebar/{reference}', [SettingsController::class, 'orderSidebar'])->name('multi-courier.order-sidebar')->permission('multi-courier.index');
        Route::get('client-config', [CourierController::class, 'clientConfig'])->name('multi-courier.client-config')->permission('multi-courier.index');
        Route::post('send', [CourierController::class, 'send'])->name('multi-courier.send')->permission('multi-courier.send');
        Route::post('bulk-send', [CourierController::class, 'bulkSend'])->name('multi-courier.bulk-send')->permission('multi-courier.send');
        Route::post('fraud-check', [CourierController::class, 'fraud'])->name('multi-courier.fraud')->permission('multi-courier.fraud');
        Route::post('sync-all', [CourierController::class, 'syncAll'])->name('multi-courier.sync-all')->permission('multi-courier.send');
        Route::post('sync/{shipment}', [CourierController::class, 'sync'])->whereNumber('shipment')->name('multi-courier.sync')->permission('multi-courier.send');
        });
    });
});
