<?php

namespace Botble\McpVendorApi\OAuth;

use Illuminate\Support\Str;

/**
 * The redirect URI allowlist.
 *
 * A URI is accepted only when it is https (loopback http is the sole exception),
 * carries no fragment, userinfo or control character, and matches either an exact
 * configured pattern or a `*` wildcard pattern. Loopback URIs match on scheme,
 * host and path only, so any port is accepted, exactly as native MCP clients
 * expect when they listen on an ephemeral port.
 */
class RedirectUriPolicy
{
    public function __construct(protected OAuthSettings $settings) {}

    public function allows(string $uri): bool
    {
        $candidate = $this->normalize($uri);

        if ($candidate === null) {
            return false;
        }

        foreach ($this->settings->redirectPatterns() as $pattern) {
            if ($this->matches(trim((string) $pattern), $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The host shown on the consent screen, so a vendor can see where the code
     * will be sent before they approve.
     */
    public function hostLabel(string $uri): string
    {
        $parts = parse_url(trim($uri));

        if (! is_array($parts) || empty($parts['host'])) {
            return 'unknown';
        }

        $host = (string) $parts['host'];

        return isset($parts['port']) ? $host.':'.$parts['port'] : $host;
    }

    public function isLoopback(string $uri): bool
    {
        $parts = $this->normalize($uri);

        return $parts !== null && $this->isLoopbackHost($parts['host']);
    }

    /**
     * @return array{scheme: string, host: string, port: int|null, path: string, query: string|null, canonical: string}|null
     */
    protected function normalize(string $uri): ?array
    {
        $uri = trim($uri);

        if ($uri === '' || strlen($uri) > 2048) {
            return null;
        }

        if (preg_match('/[\x00-\x20\x7f]/', $uri) === 1) {
            return null;
        }

        if (str_contains($uri, '#') || str_contains($uri, '@')) {
            return null;
        }

        $parts = parse_url($uri);

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $scheme = strtolower((string) $parts['scheme']);

        if (! in_array($scheme, ['https', 'http'], true)) {
            return null;
        }

        $host = strtolower((string) $parts['host']);
        $loopback = $this->isLoopbackHost($host);

        if ($scheme === 'http' && ! $loopback) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        $query = isset($parts['query']) ? (string) $parts['query'] : null;
        $port = isset($parts['port']) ? (int) $parts['port'] : null;

        return [
            'scheme' => $scheme,
            'host' => $host,
            'port' => $port,
            'path' => $path,
            'query' => $query,
            'canonical' => $scheme.'://'.$host
                .($port !== null ? ':'.$port : '')
                .$path
                .($query !== null ? '?'.$query : ''),
        ];
    }

    /**
     * @param  array{scheme: string, host: string, port: int|null, path: string, query: string|null, canonical: string}  $candidate
     */
    protected function matches(string $pattern, array $candidate): bool
    {
        if ($pattern === '') {
            return false;
        }

        if (str_contains($pattern, '*')) {
            return Str::is($pattern, $candidate['canonical']);
        }

        if ($pattern === $candidate['canonical']) {
            return true;
        }

        $loopback = $this->normalize($pattern);

        if ($loopback === null || ! $this->isLoopbackHost($loopback['host'])) {
            return false;
        }

        if ($loopback['scheme'] !== $candidate['scheme'] || $loopback['host'] !== $candidate['host']) {
            return false;
        }

        if ($loopback['query'] !== null && $loopback['query'] !== $candidate['query']) {
            return false;
        }

        // A bare loopback entry (any port) accepts any callback path, which is how a
        // native MCP client listens. An entry with a path must match it exactly.
        return in_array($loopback['path'], ['', '/'], true)
            || $loopback['path'] === $candidate['path'];
    }

    protected function isLoopbackHost(string $host): bool
    {
        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }
}
