<?php

namespace Botble\McpAdminApi\Support;

use Illuminate\Support\Str;

class PlainText
{
    public static function limit(?string $value, int $length): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $plain = trim((string) preg_replace('/\s+/u', ' ', strip_tags($value)));

        return $plain === '' ? null : Str::limit($plain, $length, '...');
    }
}
