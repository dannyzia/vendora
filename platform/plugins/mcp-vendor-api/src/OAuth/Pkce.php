<?php

namespace Botble\McpVendorApi\OAuth;

/**
 * PKCE, S256 only. A verifier that is too short or contains characters outside
 * the RFC 7636 unreserved set is rejected before the hash is compared.
 */
class Pkce
{
    public static function verify(string $verifier, string $challenge): bool
    {
        if (strlen($verifier) < 43 || strlen($verifier) > 128) {
            return false;
        }

        if (preg_match('/^[A-Za-z0-9\-._~]+$/', $verifier) !== 1) {
            return false;
        }

        return hash_equals($challenge, self::challenge($verifier));
    }

    public static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    public static function isValidChallenge(string $challenge): bool
    {
        return strlen($challenge) >= 43
            && strlen($challenge) <= 128
            && preg_match('/^[A-Za-z0-9\-._~]+$/', $challenge) === 1;
    }
}
