<?php

namespace Botble\McpVendorApi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires the token to carry at least one of the abilities declared on the
 * route, e.g. `vendor-mcp.ability:vendor:read,vendor:products`.
 *
 * The base ability (vendor:read / vendor:write) grants every scope; a scoped
 * ability grants only its own scope.
 *
 * Only explicit personal access tokens are accepted. Sanctum's createToken()
 * defaults to the wildcard ability `*`, and botble/api (SanctumTokenController,
 * AuthenticationController) creates tokens without passing abilities, so a
 * wildcard token must never be treated as "every vendor scope". Session auth
 * resolves to a TransientToken with no abilities at all and is refused too.
 */
class EnsureVendorAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $required = array_values(array_filter(array_map('trim', $abilities)));
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return response()->json([
                'message' => 'A scoped personal access token is required for this endpoint.',
                'code' => 'missing_token_ability',
                'required_abilities' => $required,
            ], 403);
        }

        $granted = array_values(array_unique(array_filter(array_map(
            'strval',
            (array) $token->abilities
        ))));

        if (in_array('*', $granted, true)) {
            return response()->json([
                'message' => 'The wildcard [*] ability is not accepted. Create a token with explicit vendor abilities.',
                'code' => 'wildcard_token_not_allowed',
                'required_abilities' => $required,
            ], 403);
        }

        if ($required === []) {
            return $next($request);
        }

        if (! $this->hasAny($granted, $required)) {
            return response()->json([
                'message' => sprintf('The current token is missing one of the [%s] abilities.', implode(', ', $required)),
                'code' => 'missing_token_ability',
                'required_abilities' => $required,
            ], 403);
        }

        return $next($request);
    }

    /**
     * @param  string[]  $granted
     * @param  string[]  $required
     */
    protected function hasAny(array $granted, array $required): bool
    {
        return array_intersect($granted, $required) !== [];
    }
}
