<?php

namespace Ashikul\BdSmsGateway\Http\Middleware;

use Ashikul\BdSmsGateway\Services\LicenseManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLicenseActivation
{
    public function __construct(private LicenseManager $licenses)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->licenses->canUsePlugin()) {
            $message = $this->licenses->isSecurityLocked()
                ? $this->licenses->securityMessage()
                : 'Activate BD SMS Gateway or continue within the available trial limit.';

            return redirect()->route('bd-sms.activation.index')->with('error_msg', $message);
        }

        return $next($request);
    }
}
