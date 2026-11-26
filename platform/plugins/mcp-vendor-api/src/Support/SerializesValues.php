<?php

namespace Botble\McpVendorApi\Support;

use BackedEnum;

trait SerializesValues
{
    protected function enumValue(mixed $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value === null || $value === '' ? null : (string) $value;
    }

    protected function dateValue(mixed $value): ?string
    {
        return $value?->toIso8601String();
    }
}
