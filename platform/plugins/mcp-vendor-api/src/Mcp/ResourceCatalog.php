<?php

namespace Botble\McpVendorApi\Mcp;

use Illuminate\Support\Facades\Config;

/**
 * Resources served by the vendor Model Context Protocol endpoint.
 *
 * A resource is read-only reference material: an agent can pull the tool
 * catalogue, the scope matrix or the connection guide without spending a tool
 * call on a live endpoint and without holding any extra ability. Nothing here
 * touches the database, so listing resources can never fail on store state.
 *
 * Every resource describes the single store bound to the bearer token; none
 * exposes another vendor's data.
 */
class ResourceCatalog
{
    public function __construct(protected ToolCatalog $tools) {}

    /**
     * @return array<int, array{uri: string, name: string, title: string, description: string, mimeType: string}>
     */
    public function all(): array
    {
        return [
            [
                'uri' => 'vendora://vendor/catalog',
                'name' => 'vendor-tool-catalog',
                'title' => 'Vendor tool catalogue',
                'description' => 'Every vendor tool with its title, description, input schema and the token ability it requires. Read this once instead of paging tools/list, and use it to check an argument name before calling a tool.',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'vendora://vendor/scopes',
                'name' => 'vendor-scope-matrix',
                'title' => 'Token scopes and what they unlock',
                'description' => 'The vendor abilities this platform issues, how many tools each one permits, and the base ability that grants every scope. Use it to tell a vendor which token scope a missing tool needs.',
                'mimeType' => 'application/json',
            ],
            [
                'uri' => 'vendora://vendor/guide',
                'name' => 'vendor-connection-guide',
                'title' => 'Connection and usage guide',
                'description' => 'How this endpoint authenticates, the order to call tools in, the confirmation flags that are never set automatically, and the error codes the API returns.',
                'mimeType' => 'text/markdown',
            ],
        ];
    }

    public function has(string $uri): bool
    {
        foreach ($this->all() as $resource) {
            if ($resource['uri'] === $uri) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{uri: string, mimeType: string, text: string}|null
     */
    public function read(string $uri): ?array
    {
        $text = match ($uri) {
            'vendora://vendor/catalog' => $this->catalogText(),
            'vendora://vendor/scopes' => $this->scopeText(),
            'vendora://vendor/guide' => $this->guideText(),
            default => null,
        };

        if ($text === null) {
            return null;
        }

        return [
            'uri' => $uri,
            'mimeType' => $this->mimeType($uri),
            'text' => $text,
        ];
    }

    protected function mimeType(string $uri): string
    {
        foreach ($this->all() as $resource) {
            if ($resource['uri'] === $uri) {
                return $resource['mimeType'];
            }
        }

        return 'text/plain';
    }

    protected function catalogText(): string
    {
        $tools = [];

        foreach ($this->tools->all() as $tool) {
            $tools[$tool['name']] = [
                'title' => $tool['title'],
                'description' => $tool['description'],
                'required_abilities' => $this->tools->abilitiesFor($tool['name']),
                'annotations' => $tool['annotations'],
                'input_schema' => $tool['inputSchema'],
            ];
        }

        return $this->encode([
            'protocol' => 'Model Context Protocol',
            'server' => 'vendora-vendor-mcp',
            'tool_count' => count($tools),
            'note' => 'required_abilities lists the token abilities that permit the tool; an empty list means any scoped token may call it.',
            'tools' => $tools,
        ]);
    }

    protected function scopeText(): string
    {
        $abilities = (array) Config::get('plugins.mcp-vendor-api.general.abilities', []);
        $scopes = [];

        foreach ($abilities as $purpose => $ability) {
            $permitted = [];

            foreach ($this->tools->all() as $tool) {
                $required = $this->tools->abilitiesFor($tool['name']);

                if ($required === [] || in_array($ability, $required, true)) {
                    $permitted[] = $tool['name'];
                }
            }

            $scopes[(string) $ability] = [
                'purpose' => (string) $purpose,
                'tools' => count($permitted),
                'names' => $permitted,
            ];
        }

        return $this->encode([
            'base_abilities' => [
                'vendor:read' => 'Grants every read tool (it is the read ability for every scope).',
                'vendor:write' => 'Grants every write tool (it is the write ability for every scope).',
            ],
            'scopes' => $scopes,
            'note' => 'A token carries the abilities it was minted with. vendor:read alone cannot write; vendor:orders cannot read products.',
        ]);
    }

    protected function guideText(): string
    {
        return implode("\n", [
            '# Vendora vendor MCP',
            '',
            'This endpoint manages the one marketplace store bound to the access token. No tool accepts a',
            'store, vendor or customer id, and a call that names another store answers 404.',
            '',
            '## Connecting',
            '',
            '- JSON-RPC over HTTP: `POST '.url('/api/v1/vendor-mcp').'` with `Authorization: Bearer <token>`.',
            '- Supported protocol versions: 2025-06-18, 2025-03-26, 2024-11-05.',
            '- A vendor session can mint and revoke tokens at `'.url('/vendor/mcp').'`.',
            '- Access needs an active subscription plan, free or paid. An expired or cancelled plan is refused',
            '  with `403 vendor_subscription_inactive`; the vendor picks a plan to come back.',
            '',
            '## Order of work',
            '',
            '1. `vendor_health` — the vendor, the store and what this token may do.',
            '2. `vendor_get_summary` — order count, revenue, low stock, subscription state.',
            '3. Read before you write: `vendor_list_orders`, `vendor_get_order`, `vendor_list_products`,',
            '   `vendor_get_product`, `vendor_list_shipments`, `vendor_list_withdrawals`.',
            '4. Write with the narrowest tool: `vendor_update_inventory`, `vendor_update_pricing`,',
            '   `vendor_update_shipment`, `vendor_confirm_order`, `vendor_update_return`.',
            '',
            '## Confirmations are never automatic',
            '',
            'These tools refuse unless the caller passes the flag, and the flag must follow an explicit human',
            'decision: `confirm_delete` (products, coupons, shipments, returns, specification rows),',
            '`confirm_cancel` (order cancellation), `confirm_purchase` (buying a Shippo label spends the store',
            'balance). Delete and cancel are permanent or notify the customer.',
            '',
            '## Money and stock',
            '',
            '- `vendor_update_inventory` and `vendor_update_pricing` change what customers pay or receive.',
            '- `vendor_request_withdrawal` deducts the amount plus the marketplace fee from the wallet at once;',
            '  an administrator still approves the payout.',
            '- `vendor_update_cod_status` with `completed` marks the order paid: only when the cash was received.',
            '',
            '## Error shape',
            '',
            'A refused call returns `isError: true` and a payload with `ok: false`, a machine `code`',
            '(`missing_token_ability`, `insufficient_balance`, `order_not_cancelable`, `return_status_locked`,',
            '`withdrawal_not_pending`, `configurable_product_pricing_unsupported`, …) and a human `message`.',
            'Fix the cause; retrying the same call unchanged will fail the same way.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function encode(array $payload): string
    {
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $json === false ? '{}' : $json;
    }
}
