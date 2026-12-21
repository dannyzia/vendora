<?php

namespace Ashikul\BdSmsGateway\Services;

use Illuminate\Http\Request;

class RequestPhoneResolver
{
    public function resolve(Request $request): ?string
    {
        $keys = [
            'phone',
            'mobile',
            'mobile_number',
            'phone_number',
            'contact_number',
            'contact_phone',
            'customer_mobile',
            'customer_phone',
            'address.phone',
            'shipping_address.phone',
            'billing_address.phone',
            'shippingAddress.phone',
            'billingAddress.phone',
        ];

        foreach ($keys as $key) {
            $value = $request->input($key);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return $this->searchRecursively($request->all());
    }

    private function searchRecursively(array $values): ?string
    {
        foreach ($values as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            $looksLikePhoneKey = str_contains($normalizedKey, 'phone')
                || str_contains($normalizedKey, 'mobile')
                || str_contains($normalizedKey, 'contact_number');

            if ($looksLikePhoneKey && is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }

            if (is_array($value)) {
                $found = $this->searchRecursively($value);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}
