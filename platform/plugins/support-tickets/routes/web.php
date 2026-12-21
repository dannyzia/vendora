<?php

declare(strict_types=1);

use Botble\Base\Facades\AdminHelper;
use Botble\SupportTickets\Http\Controllers\MemberTicketController;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\Route;

Route::group(['namespace' => 'Botble\SupportTickets\Http\Controllers'], function (): void {
    AdminHelper::registerRoutes(function (): void {
        Route::group(['prefix' => 'support-tickets', 'as' => 'st-tickets.'], function (): void {
            Route::match(['get', 'post'], '/', [
                'as'         => 'index',
                'uses'       => 'TicketController@index',
                'permission' => 'st-tickets.index',
            ]);
            Route::group(['prefix' => 'settings', 'as' => 'settings.'], function (): void {
                Route::get('general', [
                    'as'         => 'index',
                    'uses'       => 'Settings\SupportTicketsSettingController@edit',
                    'permission' => 'st-settings.manage',
                ]);
                Route::put('general', [
                    'as'         => 'update',
                    'uses'       => 'Settings\SupportTicketsSettingController@update',
                    'permission' => 'st-settings.manage',
                ]);
            });
            Route::get('{stTicket}', [
                'as'         => 'show',
                'uses'       => 'TicketController@show',
                'permission' => 'st-tickets.show',
            ]);
            Route::post('{stTicket}/reply', [
                'as'         => 'reply',
                'uses'       => 'TicketController@reply',
                'permission' => 'st-tickets.reply',
            ]);
            Route::put('{stTicket}', [
                'as'         => 'update',
                'uses'       => 'TicketController@update',
                'permission' => 'st-tickets.update',
            ]);
            Route::delete('{stTicket}', [
                'as'         => 'destroy',
                'uses'       => 'TicketController@destroy',
                'permission' => 'st-tickets.destroy',
            ]);
        });
    });

    if (defined('THEME_MODULE_SCREEN_NAME')) {
        Theme::registerRoutes(function (): void {
            Route::middleware(['member'])->group(function (): void {
                Route::prefix('customer/support-tickets')
                    ->name('public.member.support-tickets.')
                    ->group(function (): void {
                        Route::get('/', [MemberTicketController::class, 'index'])->name('index');
                        Route::get('create', [MemberTicketController::class, 'create'])->name('create');
                        Route::post('upload-media', [MemberTicketController::class, 'uploadMedia'])->name('upload-media');
                        Route::post('/', [MemberTicketController::class, 'store'])->name('store');
                        Route::get('{id}', [MemberTicketController::class, 'show'])->name('show');
                        Route::post('{id}/reply', [MemberTicketController::class, 'reply'])->name('reply');
                    });
            });
        });
    }
});
