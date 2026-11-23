<?php

namespace Botble\McpAdminApi\Support;

use Botble\McpAdminApi\Exceptions\ApiRuleViolationException;
use Throwable;

/**
 * Server-side fetch guard for `POST /media/upload` with a `url`.
 *
 * Only http/https is allowed, every resolved address must be public, redirects
 * are refused and the body is capped, so an admin token cannot be used to read
 * cloud metadata endpoints or internal services.
 */
final class UrlGuard
{
    /**
     * @return array{url: string, host: string, port: int, ip: string, scheme: string}
     */
    public static function assertSafe(string $url): array
    {
        $url = trim($url);

        if ($url === '') {
            throw new ApiRuleViolationException('url_required', 'A url is required when no file is uploaded.');
        }

        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host'])) {
            throw new ApiRuleViolationException('url_not_allowed', 'The url is not a valid absolute http(s) url.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new ApiRuleViolationException('url_not_allowed', 'Only http and https urls may be fetched.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ApiRuleViolationException('url_not_allowed', 'Credentials in the url are not allowed.');
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));

        if ($host === '' || in_array($host, ['localhost', 'localhost.localdomain'], true)) {
            throw new ApiRuleViolationException('url_not_allowed', 'Localhost urls are not allowed.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        if ($port < 1 || $port > 65535) {
            throw new ApiRuleViolationException('url_not_allowed', 'The url port is not allowed.');
        }

        $addresses = self::resolve($host);

        if ($addresses === []) {
            throw new ApiRuleViolationException('url_unresolvable', 'The url host could not be resolved.');
        }

        foreach ($addresses as $address) {
            if (! self::isPublicAddress($address)) {
                throw new ApiRuleViolationException(
                    'url_not_allowed',
                    'The url resolves to a private, loopback, link-local or reserved address.'
                );
            }
        }

        return [
            'url' => $url,
            'host' => $host,
            'port' => $port,
            'ip' => $addresses[0],
            'scheme' => $scheme,
        ];
    }

    public static function isPublicAddress(string $address): bool
    {
        $address = trim($address);

        if ($address === '') {
            return false;
        }

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        // filter_var flags loopback, private, link-local and reserved ranges but
        // not every IPv6 special range, so those are checked explicitly.
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (str_contains($address, ':')) {
            $normalized = strtolower($address);

            // Unique-local fc00::/7, loopback and unspecified.
            if (
                str_starts_with($normalized, 'fc')
                || str_starts_with($normalized, 'fd')
                || $normalized === '::1'
                || $normalized === '::'
            ) {
                return false;
            }

            // IPv4-mapped IPv6 (::ffff:127.0.0.1).
            if (str_starts_with($normalized, '::ffff:')) {
                return self::isPublicAddress(substr($normalized, 7));
            }
        }

        return true;
    }

    /**
     * @return string[]
     */
    protected static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $addresses = [];

        try {
            $ipv4 = gethostbynamel($host);

            if (is_array($ipv4)) {
                $addresses = $ipv4;
            }

            $records = @dns_get_record($host, DNS_AAAA);

            if (is_array($records)) {
                foreach ($records as $record) {
                    if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                        $addresses[] = $record['ipv6'];
                    }
                }
            }
        } catch (Throwable) {
            return [];
        }

        return array_values(array_unique(array_filter($addresses, 'is_string')));
    }
}
