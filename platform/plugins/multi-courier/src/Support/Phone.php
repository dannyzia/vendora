<?php
namespace Ashikul\MultiCourier\Support;
final class Phone {
    public static function normalize(?string $phone): string {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?: '';
        if (str_starts_with($digits, '880')) $digits = substr($digits, 3);
        if (str_starts_with($digits, '0')) $digits = substr($digits, 1);
        return strlen($digits) === 10 ? '0' . $digits : (string) $phone;
    }
    public static function validBd(?string $phone): bool { return (bool) preg_match('/^01[3-9]\d{8}$/', self::normalize($phone)); }
}
