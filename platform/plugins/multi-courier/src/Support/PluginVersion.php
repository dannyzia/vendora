<?php

namespace Ashikul\MultiCourier\Support;

final class PluginVersion
{
    public static function current(): string
    {
        static $version;

        if (is_string($version)) {
            return $version;
        }

        $file = dirname(__DIR__, 2) . '/plugin.json';

        try {
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
            $version = trim((string) ($data['version'] ?? '3.4.5'));
        } catch (\Throwable) {
            $version = '3.4.5';
        }

        return $version !== '' ? $version : '3.4.5';
    }
}
