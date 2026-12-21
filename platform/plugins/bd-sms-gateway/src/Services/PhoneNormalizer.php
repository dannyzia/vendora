<?php

namespace Ashikul\BdSmsGateway\Services;

use InvalidArgumentException;

class PhoneNormalizer
{
    public function normalize(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone) ?: '';

        if (str_starts_with($phone, '00880')) {
            $phone = substr($phone, 2);
        }

        if (str_starts_with($phone, '01')) {
            $phone = '88' . $phone;
        } elseif (preg_match('/^1[3-9]\d{8}$/', $phone)) {
            $phone = '880' . $phone;
        }

        if (! preg_match((string) config('bd-sms.phone_regex', '/^8801[3-9]\d{8}$/'), $phone)) {
            throw new InvalidArgumentException('Please enter a valid Bangladesh mobile number.');
        }

        return $phone;
    }

    public function variants(string $phone): array
    {
        $canonical = $this->normalize($phone);
        $local = '0' . substr($canonical, 3);
        $international = '+' . $canonical;
        $withoutCountryCode = substr($canonical, 2);

        return array_values(array_unique([
            $canonical,
            $international,
            $local,
            $withoutCountryCode,
        ]));
    }
}
