<?php

namespace Botble\McpAdminApi\Support;

use Illuminate\Support\Arr;

/**
 * Detects secret setting keys and masks their values.
 *
 * Every Phase 3 read path masks a secret value before it leaves the API, every
 * audit row stores "[REDACTED]" instead of the value, and a write that sends the
 * mask back is ignored so a partial update can never overwrite a real secret
 * with asterisks.
 */
class SecretMasker
{
    public const MASK = '********';

    public const REDACTED = '[REDACTED]';

    /**
     * Case-insensitive substrings that mark a setting key as secret.
     *
     * @var string[]
     */
    protected const PATTERNS = [
        'secret',
        'password',
        'pass',
        'token',
        'api_key',
        'apikey',
        'private_key',
        'client_secret',
        'webhook',
        'signature',
        'store_password',
        'auth_key',
        'access_key',
        'encryption_key',
    ];

    public function isSecretKey(string $key): bool
    {
        $key = mb_strtolower($key);

        foreach (self::PATTERNS as $pattern) {
            if (str_contains($key, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The value a read may return: the mask when a value exists, null when not.
     */
    public function maskValue(string $key, mixed $value): mixed
    {
        if (! $this->isSecretKey($key)) {
            return $this->normalize($value);
        }

        return $this->isEmpty($value) ? null : self::MASK;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function maskValues(array $values): array
    {
        $masked = [];

        foreach ($values as $key => $value) {
            $masked[$key] = $this->maskValue((string) $key, $value);
        }

        return $masked;
    }

    /**
     * A value an operator is allowed to see in an audit row.
     */
    public function redact(string $key, mixed $value): mixed
    {
        if ($this->isSecretKey($key)) {
            return $this->isEmpty($value) ? null : self::REDACTED;
        }

        return $this->maskValue($key, $value);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function redactValues(array $values): array
    {
        return Arr::map($values, fn (mixed $value, string $key): mixed => $this->redact($key, $value));
    }

    public function isMaskPlaceholder(mixed $value): bool
    {
        return $value === self::MASK;
    }

    protected function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    protected function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $value === null ? null : (string) $value;
    }
}
