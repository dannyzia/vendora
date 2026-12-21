<?php

use Botble\Ecommerce\Http\Middleware\RedirectIfNotCustomer;
use Botble\McpVendorApi\Http\Controllers\OAuth\AuthorizationController;
use Botble\McpVendorApi\Http\Controllers\OAuth\AuthorizationServerMetadataController;
use Botble\McpVendorApi\Http\Controllers\OAuth\ClientRegistrationController;
use Botble\McpVendorApi\Http\Controllers\OAuth\ProtectedResourceMetadataController;
use Botble\McpVendorApi\Http\Controllers\OAuth\RevocationController;
use Botble\McpVendorApi\Http\Controllers\OAuth\TokenController;
use Illuminate\Support\Facades\Route;

/*
 * OAuth 2.1 authorization server for the Vendor MCP connector flow.
 *
 * Registration, token and revocation are machine-to-machine and are deliberately
 * outside the "web" group: they carry no session and must not need a CSRF token.
 * Only the consent screen uses the vendor's browser session.
 */
if (! config('plugins.mcp-vendor-api.general.oauth.enabled', true)) {
    return;
}

Route::as('mcp-vendor-api.oauth.')
    ->group(function (): void {
        Route::get('.well-known/oauth-authorization-server', AuthorizationServerMetadataController::class)
            ->name('metadata');

        Route::get('.well-known/oauth-protected-resource/api/v1/vendor-mcp', ProtectedResourceMetadataController::class)
            ->name('protected-resource');

        Route::post('oauth/register', ClientRegistrationController::class)
            ->middleware('throttle:vendor-mcp-oauth-register')
            ->name('register');

        Route::post('oauth/token', TokenController::class)
            ->middleware('throttle:vendor-mcp-oauth-token')
            ->name('token');

        Route::post('oauth/revoke', RevocationController::class)->name('revoke');

        Route::middleware(['web', RedirectIfNotCustomer::class])
            ->group(function (): void {
                Route::get('oauth/authorize', [AuthorizationController::class, 'show'])->name('authorize');
                Route::post('oauth/authorize', [AuthorizationController::class, 'consent'])->name('authorize.consent');
            });
    });
