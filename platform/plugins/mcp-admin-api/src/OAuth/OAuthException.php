<?php

namespace Botble\McpAdminApi\OAuth;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * One OAuth 2.1 error, rendered as the RFC 6749 error body.
 *
 * An authorize request may carry a redirect URI that has already been validated
 * against the client registration and the allowlist; once it has, errors are
 * redirected back to the client instead of shown to the administrator. Anything
 * raised before that point has no redirect target and is rendered as JSON.
 */
class OAuthException extends RuntimeException
{
    public function __construct(
        public readonly string $error,
        string $description,
        public readonly int $status = 400,
        public readonly ?string $redirectUri = null,
        public readonly string $state = ''
    ) {
        parent::__construct($description);
    }

    public function description(): string
    {
        return $this->getMessage();
    }

    public function withRedirect(?string $redirectUri, string $state = ''): self
    {
        return new self($this->error, $this->description(), $this->status, $redirectUri, $state);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'error' => $this->error,
            'error_description' => $this->description(),
        ];
    }

    public function response(): JsonResponse
    {
        return response()->json($this->toArray(), $this->status, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    public static function invalidRequest(string $description): self
    {
        return new self('invalid_request', $description);
    }

    public static function invalidClient(string $description): self
    {
        return new self('invalid_client', $description, 401);
    }

    public static function invalidGrant(string $description): self
    {
        return new self('invalid_grant', $description);
    }

    public static function invalidScope(string $description): self
    {
        return new self('invalid_scope', $description);
    }

    public static function accessDenied(string $description): self
    {
        return new self('access_denied', $description, 403);
    }

    public static function unsupportedGrantType(string $description): self
    {
        return new self('unsupported_grant_type', $description);
    }
}
