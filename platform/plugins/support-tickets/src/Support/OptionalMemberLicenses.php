<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Support;

use Botble\Member\Models\Member;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * İsteğe bağlı License Manager entegrasyonu — eklenti bağımlılığı yok, tablo/model yoksa boş döner.
 */
final class OptionalMemberLicenses
{
    private const LM_LICENSE_CLASS = 'Botble\LicenseManager\Models\LmLicense';

    /**
     * @return array<int, string> [license_id => label]
     */
    public static function choicesForMember(Member $member): array
    {
        if (! class_exists(self::LM_LICENSE_CLASS)) {
            return [];
        }

        if (! Schema::hasTable('lm_licenses')) {
            return [];
        }

        $licenseModel = self::LM_LICENSE_CLASS;

        $licenses = $licenseModel::query()
            ->where('member_id', $member->getKey())
            ->with('product')
            ->orderByDesc('id')
            ->get(['id', 'license_key', 'product_id']);

        $out = [];
        foreach ($licenses as $license) {
            $productName = $license->product?->name;
            $keyShort = Str::limit((string) $license->license_key, 24, '…');
            $out[$license->getKey()] = trim(($productName ? $productName . ' — ' : '') . $keyShort);
        }

        return $out;
    }

    public static function isAvailable(): bool
    {
        return class_exists(self::LM_LICENSE_CLASS)
            && Schema::hasTable('lm_licenses');
    }
}
