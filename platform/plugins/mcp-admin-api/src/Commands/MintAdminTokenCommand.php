<?php

namespace Botble\McpAdminApi\Commands;

use Botble\ACL\Models\User;
use Illuminate\Console\Command;

class MintAdminTokenCommand extends Command
{
    protected $signature = 'mcp-admin:token
        {email : Email address of the admin account}
        {--name=mcp-admin : Token name shown in the audit trail}
        {--abilities=mcp:read : Comma separated abilities (mcp:read,mcp:write)}
        {--days=30 : Number of days until the token expires}
        {--allow-super-admin : Explicitly allow minting a token for a super admin}
        {--revoke-existing : Revoke existing tokens with the same name first}';

    protected $description = 'Mint a narrowly scoped, expiring Sanctum token for the Admin MCP server';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $days = (int) $this->option('days');
        $name = trim((string) $this->option('name')) ?: 'mcp-admin';

        if ($days < 1) {
            $this->error('The --days option must be at least 1.');

            return self::FAILURE;
        }

        $allowedAbilities = array_values((array) config('plugins.mcp-admin-api.general.abilities', [
            'read' => 'mcp:read',
            'write' => 'mcp:write',
        ]));

        $abilities = array_values(array_unique(array_filter(array_map(
            'trim',
            explode(',', (string) $this->option('abilities'))
        ))));

        if ($abilities === []) {
            $this->error('At least one ability is required.');

            return self::FAILURE;
        }

        $invalidAbilities = array_diff($abilities, $allowedAbilities);

        if ($invalidAbilities !== []) {
            $this->error(sprintf(
                'Unknown abilities: %s. Allowed abilities: %s.',
                implode(', ', $invalidAbilities),
                implode(', ', $allowedAbilities)
            ));

            return self::FAILURE;
        }

        /** @var User|null $user */
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error(sprintf('No admin account found for [%s].', $email));

            return self::FAILURE;
        }

        if ($user->isSuperUser() && ! $this->option('allow-super-admin')) {
            $this->error(
                'Refusing to mint a token for a super admin. Re-run with --allow-super-admin if this is intentional.'
            );

            return self::FAILURE;
        }

        if ($this->option('revoke-existing')) {
            $revoked = $user->tokens()->where('name', $name)->delete();
            $this->info(sprintf('Revoked %d existing token(s) named [%s].', $revoked, $name));
        }

        $expiresAt = now()->addDays($days);

        $token = $user->createToken($name, $abilities, $expiresAt);

        $this->info('Admin MCP token created. Copy it now; it will not be shown again.');
        $this->table(
            ['Admin ID', 'Email', 'Token name', 'Abilities', 'Expires at'],
            [[
                $user->getKey(),
                $user->email,
                $name,
                implode(', ', $abilities),
                $expiresAt->toDateTimeString(),
            ]]
        );

        $this->line('');
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
