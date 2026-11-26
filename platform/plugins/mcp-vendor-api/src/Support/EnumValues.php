<?php

namespace Botble\McpVendorApi\Support;

use Botble\Base\Supports\Enum;

class EnumValues
{
    /**
     * Botble's Enum::values() returns Enum instances; validation rules need scalars.
     *
     * @param  class-string<Enum>  $enum
     */
    public static function of(string $enum): array
    {
        return array_values($enum::toArray());
    }
}
