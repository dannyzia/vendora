<?php

use Botble\McpAdminApi\Http\Controllers\OAuth\AuthorizationController;
use Botble\McpAdminApi\Http\Controllers\OAuth\AuthorizationServerMetadataController;
use Botble\McpAdminApi\Http\Controllers\OAuth\ClientRegistrationController;
use Botble\McpAdminApi\Http\Controllers\OAuth\ProtectedResourceMetadataController;
use Botble\McpAdminApi\Http\Controllers\OAuth\RevocationController;
use Botble\McpAdminApi\Http\Controllers\OAuth\TokenController;
use Illuminate\Support\Facades\Route;

/*
 * OAuth 2.1 authorization server for the Admin MCP connector flow.
 *
 * mcp-vendor-api already owns `/.well-known/oauth-authorization-server` and
 * `/oauth/*` on this host, so this server lives under its own `/admin-mcp` issuer:
 * RFC 8414 path insertion puts its discovery document at
 * `/.well-known/oauth-authorization-server/admin-mcp`.
 *
 * Registration, token and revocation are machine-to-machine and are deliberately
 * outside the "web" group: they carry no session and must not need a CSRF token.
 * Only the consent screen uses the administrator's browser session.
 */
if (! config('plugins.mcp-admin-api.general.oauth.enabled', true)) {
    return;
}

Route::as('mcp-admin-api.oauth.')
    ->group(function (): void {
        Route::get('.well-known/oauth-authorization-server/admin-mcp', AuthorizationServerMetadataController::class)
            ->name('metadata');

        /*
         * Same document under the issuer's own path.
         *
         * RFC 8414 inserts the well-known between the host and the issuer path
         * (the route above). Google's Gemini connector does the opposite: it appends
         * `/.well-known/oauth-authorization-server` to the issuer, and it treats the
         * first URL that answers - 403 included - as final. Without these two routes
         * Gemini reports "this MCP server uses an authentication method Gemini
         * doesn't support" and never offers a sign-in.
         */
        Route::get('admin-mcp/.well-known/oauth-authorization-server', AuthorizationServerMetadataController::class)
            ->name('metadata.subpath');

        Route::get('admin-mcp/.well-known/openid-configuration', AuthorizationServerMetadataController::class)
            ->name('metadata.openid');

        Route::get('.well-known/oauth-protected-resource/api/v1/admin-mcp', ProtectedResourceMetadataController::class)
            ->name('protected-resource');

        // RFC 9728 path insertion for the resource itself, without the trailing
        // segment dropped by the route above.
        Route::get('.well-known/oauth-protected-resource/api/v1/admin-mcp/mcp', ProtectedResourceMetadataController::class)
            ->name('protected-resource.exact');

        Route::post('admin-mcp/oauth/register', ClientRegistrationController::class)
            ->middleware('throttle:mcp-admin-oauth-register')
            ->name('register');

        Route::post('admin-mcp/oauth/token', TokenController::class)
            ->middleware('throttle:mcp-admin-oauth-token')
            ->name('token');

        Route::post('admin-mcp/oauth/revoke', RevocationController::class)->name('revoke');

        Route::middleware(['web'])
            ->group(function (): void {
                Route::get('admin-mcp/oauth/authorize', [AuthorizationController::class, 'show'])->name('authorize');
                Route::post('admin-mcp/oauth/authorize', [AuthorizationController::class, 'consent'])->name('authorize.consent');
            });
    });
