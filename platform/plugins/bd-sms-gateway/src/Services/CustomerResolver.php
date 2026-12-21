<?php

namespace Ashikul\BdSmsGateway\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CustomerResolver
{
    public function __construct(private PhoneNormalizer $phones)
    {
    }

    public function findByPhone(string $phone): ?Model
    {
        if (! class_exists('Botble\\Ecommerce\\Models\\Customer')) {
            return null;
        }

        $modelClass = 'Botble\\Ecommerce\\Models\\Customer';
        $variants = $this->phones->variants($phone);

        return $modelClass::query()
            ->whereIn('phone', $variants)
            ->first();
    }

    public function findOrCreateByPhone(string $phone): ?Model
    {
        $phone = $this->phones->normalize($phone);
        $existing = $this->findByPhone($phone);

        if ($existing) {
            return $existing;
        }

        if (! class_exists('Botble\\Ecommerce\\Models\\Customer')) {
            return null;
        }

        $modelClass = 'Botble\\Ecommerce\\Models\\Customer';
        $digits = preg_replace('/\D+/', '', $phone) ?: Str::random(10);
        $email = 'phone-' . $digits . '@customer.local';
        $emailOwner = $modelClass::query()->where('email', $email)->first();
        if ($emailOwner) {
            $emailOwner->forceFill(['phone' => $phone]);
            if (Schema::hasColumn($emailOwner->getTable(), 'phone_verified_at')) {
                $emailOwner->forceFill(['phone_verified_at' => now()]);
            }
            $emailOwner->save();
            return $emailOwner;
        }

        $customer = new $modelClass();
        $attributes = [
            'name' => 'Customer ' . substr($digits, -4),
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make(Str::random(40)),
        ];

        $table = $customer->getTable();
        if (Schema::hasColumn($table, 'confirmed_at')) {
            $attributes['confirmed_at'] = now();
        }
        if (Schema::hasColumn($table, 'email_verified_at')) {
            $attributes['email_verified_at'] = now();
        }
        if (Schema::hasColumn($table, 'phone_verified_at')) {
            $attributes['phone_verified_at'] = now();
        }
        if (Schema::hasColumn($table, 'status')) {
            $attributes['status'] = 'activated';
        }

        $customer->forceFill($attributes);
        $customer->save();

        return $customer;
    }

    public function phoneExists(string $phone): bool
    {
        return $this->findByPhone($phone) !== null;
    }
}
