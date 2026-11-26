<?php

namespace Botble\McpVendorApi\Commands;

use Botble\McpVendorApi\OAuth\OAuthSettings;
use Botble\McpVendorApi\OAuth\OAuthStore;
use Illuminate\Console\Command;

class PruneOAuthClientsCommand extends Command
{
    protected $signature = 'mcp-vendor:prune-oauth
        {--days= : Delete dynamic clients that never completed a consent after this many days}';

    protected $description = 'Delete unused dynamically registered OAuth clients and their pending credentials';

    public function handle(OAuthStore $store, OAuthSettings $settings): int
    {
        $days = (int) ($this->option('days') ?: $settings->unusedClientDays());

        $deleted = $store->pruneUnusedClients($days);

        $this->info(sprintf('Pruned %d unused OAuth client(s) older than %d day(s).', $deleted, $days));

        return self::SUCCESS;
    }
}
