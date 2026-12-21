<?php

namespace Ashikul\MultiCourier\Http\Middleware;

use Ashikul\MultiCourier\Services\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLicenseActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app(LicenseService::class)->isActive()) {
            return redirect()
                ->route('multi-courier.license')
                ->withErrors(['license' => 'Activate Multi Courier BD before using its courier features.']);
        }

        return $next($request);
    }
}
