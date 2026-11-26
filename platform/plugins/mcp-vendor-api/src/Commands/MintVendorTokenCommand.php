<?php

namespace Botble\McpVendorApi\Commands;

use Botble\Marketplace\Models\Vendor;
use Botble\McpVendorApi\Services\VendorMcpTokenService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class MintVendorTokenCommand extends Command
{
    protected $signature = 'mcp-vendor:token
        {email : Email address of the marketplace vendor account}
        {--name=vendor-mcp : Token name kept for revocation and the vendor panel}
        {--abilities=vendor:read : Comma separated abilities (vendor:read,vendor:write,vendor:products,vendor:orders,vendor:inventory,vendor:payouts)}
        {--days=0 : Days until the token expires; 0 (the default) means it never expires}
        {--revoke-existing : Revoke existing tokens with the same name first}';

    protected $description = 'Mint a store-scoped Sanctum token for the Vendor MCP server (never expires by default)';

    public function handle(VendorMcpTokenService $tokenService): int
    {
        $email = (string) $this->argument('email');
        $name = $tokenService->tokenName((string) $this->option('name'));
        $days = (int) $this->option('days');

        if ($days < 0) {
            $this->error('The --days option must be 0 (never expires) or a positive number.');

            return self::FAILURE;
        }

        $abilities = array_values(array_unique(array_filter(array_map(
            'trim',
            explode(',', (string) $this->option('abilities'))
        ))));

        try {
            $abilities = $tokenService->normaliseAbilities($abilities);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        /** @var Vendor|null $vendor */
        $vendor = Vendor::query()->where('email', $email)->first();

        if (! $vendor) {
            $this->error(sprintf('No marketplace vendor found for [%s].', $email));

            return self::FAILURE;
        }

        if (! $vendor->store()->exists()) {
            $this->warn('This vendor has no store yet; the API will answer 403 vendor_store_unavailable until one exists.');
        }

        if ($this->option('revoke-existing')) {
            $revoked = $tokenService->revokeNamed($vendor, $name);
            $this->info(sprintf('Revoked %d existing token(s) named [%s].', $revoked, $name));
        }

        $token = $tokenService->create($vendor, $abilities, $name, $days);
        $expiresAt = $token->accessToken->expires_at;

        $this->info('Vendor MCP token created. Copy it now; it will not be shown again.');
        $this->table(
            ['Vendor ID', 'Email', 'Store', 'Token name', 'Abilities', 'Expires at'],
            [[
                $vendor->getKey(),
                $vendor->email,
                $vendor->store?->name ?? '-',
                $name,
                implode(', ', $abilities),
                $expiresAt?->toDateTimeString() ?? 'never',
            ]]
        );

        $this->line('');
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
