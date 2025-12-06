<?php

namespace Botble\Rfq\Supports;

use Illuminate\Support\Arr;

class RfqHelper
{
    public function getConfig(?string $key = null, $default = null)
    {
        $config = config('plugins.rfq.general');

        if ($key) {
            return Arr::get($config, $key, $default);
        }

        return $config;
    }

    public function getDefaultValidityDays(): int
    {
        return (int) $this->getConfig('default_validity_days', 30);
    }

    public function getMaxFileSize(): int
    {
        return (int) $this->getConfig('max_file_size_mb', 10);
    }

    public function getAllowedFileTypes(): array
    {
        return $this->getConfig('allowed_file_types', ['xlsx', 'xls', 'csv']);
    }

    public function getPlatformCommission(): float
    {
        return (float) $this->getConfig('platform_commission', 5);
    }
}
