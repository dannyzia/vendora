<?php

namespace Botble\McpVendorApi\Commands;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Services\VendorAccessPolicy;
use Botble\McpVendorApi\Services\VendorMcpAccessSync;
use Botble\McpVendorApi\Services\VendorMcpTokenService;
use Illuminate\Console\Command;

class SyncVendorTokensCommand extends Command
{
    protected $signature = 'mcp-vendor:sync-tokens
        {--dry-run : Report what would change without minting or revoking anything}
        {--email= : Only reconcile this vendor email}';

    protected $description = 'Provision or revoke vendor MCP tokens to match each vendor\'s store and subscription state';

    public function handle(
        VendorMcpAccessSync $sync,
        VendorMcpTokenService $tokens,
        VendorAccessPolicy $policy
    ): int {
        $dryRun = (bool) $this->option('dry-run');
        $email = $this->option('email');

        $query = Vendor::query()->orderBy('id');

        if ($email) {
            $query->where('email', (string) $email);

            if (! $query->exists()) {
                $this->error(sprintf('No marketplace vendor found for [%s].', $email));

                return self::FAILURE;
            }
        }

        $counts = [
            VendorMcpAccessSync::PROVISIONED => 0,
            VendorMcpAccessSync::REVOKED => 0,
            VendorMcpAccessSync::KEPT => 0,
            VendorMcpAccessSync::SKIPPED => 0,
            VendorMcpAccessSync::FAILED => 0,
        ];

        $query->chunkById(100, function ($vendors) use ($sync, $tokens, $policy, $dryRun, &$counts): void {
            foreach ($vendors as $vendor) {
                $counts[$dryRun ? $this->preview($vendor, $policy, $tokens) : $sync->sync($vendor)]++;
            }
        });

        $this->table(
            ['Provisioned', 'Revoked', 'Kept', 'Skipped', 'Failed'],
            [[
                $counts[VendorMcpAccessSync::PROVISIONED],
                $counts[VendorMcpAccessSync::REVOKED],
                $counts[VendorMcpAccessSync::KEPT],
                $counts[VendorMcpAccessSync::SKIPPED],
                $counts[VendorMcpAccessSync::FAILED],
            ]]
        );

        if ($dryRun) {
            $this->components->info('Dry run: no token was minted or revoked.');
        }

        return self::SUCCESS;
    }

    /**
     * What sync() would do, decided without writing anything.
     */
    protected function preview(Vendor $vendor, VendorAccessPolicy $policy, VendorMcpTokenService $tokens): string
    {
        $allowed = $policy->evaluate($vendor)['allowed'];

        if ($allowed) {
            if (! config('plugins.mcp-vendor-api.general.automation.auto_provision', true)) {
                return VendorMcpAccessSync::SKIPPED;
            }

            return $tokens->hasUsableToken($vendor)
                ? VendorMcpAccessSync::KEPT
                : VendorMcpAccessSync::PROVISIONED;
        }

        if (! config('plugins.mcp-vendor-api.general.automation.revoke_on_suspension', true)) {
            return VendorMcpAccessSync::SKIPPED;
        }

        return $tokens->count($vendor) > 0 ? VendorMcpAccessSync::REVOKED : VendorMcpAccessSync::KEPT;
    }
}
