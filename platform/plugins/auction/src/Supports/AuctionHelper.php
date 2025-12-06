<?php

namespace Vendora\Auction\Supports;

use Illuminate\Support\Arr;

class AuctionHelper
{
    public function getConfig(?string $key = null, $default = null)
    {
        $config = config('plugins.auction.general');

        if ($key) {
            return Arr::get($config, $key, $default);
        }

        return $config;
    }

    public function allowGuestSellers(): bool
    {
        return (bool) $this->getConfig('allow_guest_sellers', true);
    }

    public function getDefaultDuration(): int
    {
        return (int) $this->getConfig('default_duration', 7);
    }

    public function getMinBidIncrement(): float
    {
        return (float) $this->getConfig('min_bid_increment', 5);
    }

    public function getPlatformCommission(): float
    {
        return (float) $this->getConfig('platform_commission', 10);
    }

    public function getAutoExtendMinutes(): int
    {
        return (int) $this->getConfig('auto_extend_minutes', 5);
    }

    public function getExtensionDuration(): int
    {
        return (int) $this->getConfig('extension_duration', 10);
    }

    public function getMaxGuestAuctions(): int
    {
        return (int) $this->getConfig('max_guest_auctions', 5);
    }

    public function getDepositThreshold(): float
    {
        return (float) $this->getConfig('deposit_threshold', 10000);
    }

    public function getDepositPercentage(): float
    {
        return (float) $this->getConfig('deposit_percentage', 10);
    }

    public function formatPrice(float $price): string
    {
        return number_format($price, 2) . ' ৳';
    }
}
