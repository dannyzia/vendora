<?php

namespace Ashikul\MultiCourier\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Config
{
    public static function steadfastReady(): bool
    {
        return trim((string) setting('multi_courier_steadfast_api_key')) !== ''
            && trim((string) setting('multi_courier_steadfast_secret_key')) !== '';
    }

    public static function pathaoReady(): bool
    {
        return trim((string) setting('multi_courier_pathao_client_id')) !== ''
            && trim((string) setting('multi_courier_pathao_client_secret')) !== ''
            && trim((string) setting('multi_courier_pathao_username')) !== ''
            && trim((string) setting('multi_courier_pathao_password')) !== '';
    }


    public static function carrybeeReady(): bool
    {
        return trim((string) setting('multi_courier_carrybee_client_id')) !== ''
            && trim((string) setting('multi_courier_carrybee_client_secret')) !== ''
            && trim((string) setting('multi_courier_carrybee_client_context')) !== '';
    }

    public static function genericReady(string $service): bool
    {
        $baseUrl = trim((string) setting('multi_courier_' . $service . '_base_url'));
        $host = (string) parse_url($baseUrl, PHP_URL_HOST);

        return trim((string) setting('multi_courier_' . $service . '_api_key')) !== ''
            && $baseUrl !== ''
            && ! preg_match('~(^|\.)example\.(com|org|net)$~i', $host)
            && trim((string) setting('multi_courier_' . $service . '_send_endpoint')) !== ''
            && trim((string) setting('multi_courier_' . $service . '_status_endpoint')) !== '';
    }

    public static function fraudReady(): bool
    {
        return trim((string) setting('multi_courier_fraud_url', 'https://api.bdcourier.com/courier-check')) !== ''
            && trim((string) setting('multi_courier_fraud_token')) !== '';
    }

    public static function enabled(string $service): bool
    {
        return match ($service) {
            'steadfast' => self::userEnabled('steadfast') && self::steadfastReady(),
            'pathao' => self::userEnabled('pathao') && self::pathaoReady(),
            'carrybee' => self::userEnabled('carrybee') && self::carrybeeReady(),
            'paperfly', 'redx' => self::userEnabled($service) && self::genericReady($service),
            'fraud' => self::fraudReady(),
            default => false,
        };
    }

    public static function userEnabled(string $service): bool
    {
        return match ($service) {
            'steadfast' => self::flag('steadfast_enabled', true),
            'pathao' => self::flag('pathao_enabled', true),
            'carrybee', 'paperfly', 'redx' => self::flag($service . '_enabled', false),
            default => false,
        };
    }

    /**
     * Read the saved switch directly from Botble's settings table.
     *
     * Botble may keep a long-lived in-memory settings repository while the dashboard
     * menu is being built. Reading the persisted row here prevents a newly enabled
     * courier from disappearing until caches are manually cleared.
     */
    public static function flag(string $key, bool $default): bool
    {
        $fullKey = 'multi_courier_' . $key;
        $value = null;

        try {
            if (Schema::hasTable('settings')) {
                $value = DB::table('settings')->where('key', $fullKey)->value('value');
            }
        } catch (\Throwable) {
            // Fall back to Botble's setting helper during install/migration requests.
        }

        if ($value === null) {
            $value = setting($fullKey, $default ? '1' : '0');
        }

        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }
}
