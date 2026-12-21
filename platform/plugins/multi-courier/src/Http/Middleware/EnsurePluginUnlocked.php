<?php

namespace Ashikul\MultiCourier\Http\Middleware;

use Ashikul\MultiCourier\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePluginUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $license = app(LicenseService::class);
        if (! $license->isSecurityLocked()) {
            return $next($request);
        }

        $message = $license->securityMessage() ?: 'This Multi Courier installation is locked. Only the License Manager administrator can unlock it.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'status' => 'locked',
                'message' => $message,
                'support_whatsapp' => (string) config('plugins.multi-courier.licenses.whatsapp', 'https://wa.me/8801671410831'),
                'support_website' => (string) config('plugins.multi-courier.licenses.website', 'https://ashikul.info'),
            ], 423);
        }

        if (auth()->check()) {
            return redirect()->route('multi-courier.license')->withErrors(['license' => $message]);
        }

        return response($message, 423);
    }
}
