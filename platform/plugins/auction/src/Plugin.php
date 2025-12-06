<?php

namespace Vendora\Auction;

use Botble\PluginManagement\Abstracts\PluginOperationAbstract;
use Illuminate\Support\Facades\Schema;

class Plugin extends PluginOperationAbstract
{
    public static function activated(): void
    {
        // Run migrations when plugin is activated
    }

    public static function deactivated(): void
    {
        // Cleanup when plugin is deactivated
    }

    public static function removed(): void
    {
        Schema::dropIfExists('auction_questions');
        Schema::dropIfExists('auction_watchers');
        Schema::dropIfExists('auction_bids');
        Schema::dropIfExists('auctions');
    }
}
