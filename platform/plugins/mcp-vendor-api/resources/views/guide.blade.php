<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vendor MCP guide</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; background: #f4f6f9; color: #1f2937;
            font: 15px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
        .wrap { max-width: 880px; margin: 0 auto; display: grid; gap: 18px; }
        h1 { margin: 0 0 4px; font-size: 24px; }
        h2 { margin: 0 0 12px; font-size: 16px; }
        h3 { margin: 18px 0 8px; font-size: 14px; }
        p { margin: 0 0 10px; }
        ol, ul { margin: 0 0 10px; padding-left: 20px; }
        li { margin-bottom: 5px; }
        .muted { color: #6b7280; font-size: 13px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 20px; }
        .lead { max-width: 720px; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; }
        pre { background: #111827; color: #e5e7eb; padding: 14px; border-radius: 8px; overflow-x: auto; margin: 0 0 12px; }
        .url { display: block; padding: 11px 12px; background: #f9fafb; border: 1px solid #e5e7eb;
            border-radius: 8px; word-break: break-all; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 9px 8px; border-bottom: 1px solid #eef1f5; vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        .tag { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px;
            background: #eff6ff; color: #1d4ed8; white-space: nowrap; }
        .tag-default { background: #ecfdf5; color: #047857; }
        .tag-never { background: #fef2f2; color: #991b1b; }
        .alert { border-radius: 10px; padding: 14px 16px; font-size: 14px; margin-bottom: 12px; }
        .alert-warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
        .alert-info { background: #eff6ff; border: 1px solid #bfdbfe; }
        details { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 18px 20px; }
        details > summary { cursor: pointer; font-weight: 600; }
        details[open] > summary { margin-bottom: 14px; }
        .back { display: inline-block; margin-top: 6px; color: #2563eb; font-size: 14px; }
        .grid { display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
        .mode h3 { margin-top: 0; }
    </style>
</head>
<body>
<div class="wrap">
    <div>
        <h1>Vendor MCP guide</h1>
        <p class="muted lead">What an AI assistant can do with your store, the access you approve, and how to connect it safely. Everything here applies to {{ parse_url($guide['issuer'], PHP_URL_HOST) ?: 'this marketplace' }} only.</p>
        <a class="back" href="{{ $guide['setup_url'] }}">&larr; Back to MCP setup</a>
    </div>

    {{-- 1. Why connect --}}
    <div class="card">
        <h2>Why connect your store</h2>
        <ul>
            <li><strong>Your store, nobody else's.</strong> The connection is bound to your vendor account and store. No tool accepts a store id, vendor id or customer id, so an assistant can never reach another seller's data.</li>
            <li><strong>Read first, write only if you tick it.</strong> Every approval includes <code>{{ $guide['default_scope'] }}</code>. Changing products, stock or shipments needs one of the optional scopes, and you choose them on the approval screen.</li>
            <li><strong>No password sharing.</strong> Your assistant signs in through this marketplace and receives its own short-lived access token ({{ $guide['access_token_minutes'] }} minutes) that refreshes silently for up to {{ $guide['refresh_token_days'] }} days.</li>
            <li><strong>Per-app revocation.</strong> Each app you approve appears under <em>Connected apps</em>. Revoking one kills its refresh and access tokens immediately and leaves your other apps connected.</li>
            <li><strong>Money movement stays yours.</strong> Payouts and withdrawals can never be authorized through this connection, and neither can changes to your store profile.</li>
            <li><strong>Cut everything at once.</strong> Rotating your connector credentials retires the old client id and secret and revokes every grant they held.</li>
        </ul>
    </div>

    {{-- 2. The scope model, read from the live OAuth config --}}
    <div class="card">
        <h2>What you approve</h2>
        <p class="muted">Scopes are the only thing that decides what an assistant may call. Approval always includes read access; the rest is your choice, per app.</p>
        <table>
            <thead>
            <tr>
                <th>Scope</th>
                <th>When</th>
                <th>What it allows</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td><code>{{ $guide['default_scope'] }}</code></td>
                <td><span class="tag tag-default">Always</span></td>
                <td>Store profile, subscription, product list and details, order list and details, and the store summary.</td>
            </tr>
            @foreach ($guide['optional_scopes'] as $scope)
                <tr>
                    <td><code>{{ $scope['ability'] }}</code></td>
                    <td><span class="tag">Opt-in</span></td>
                    <td>
                        {{ $scope['label'] }}
                        @if ($scope['ability'] === 'vendor:products')
                            — create, update and delete products, prices and variations.
                        @elseif ($scope['ability'] === 'vendor:inventory')
                            — stock quantity, stock status and storehouse management.
                        @elseif ($scope['ability'] === 'vendor:orders')
                            — shipment status, tracking number, carrier, tracking link and dates.
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        @if (! empty($guide['blocked_abilities']))
            <p class="alert alert-warn" style="margin-top:14px">
                Never granted through an AI assistant:
                @foreach ($guide['blocked_abilities'] as $ability)
                    <code>{{ $ability }}</code>@if (! $loop->last), @endif
                @endforeach
                — store profile edits, revenue and withdrawal reads, and withdrawal requests stay on the manual token described at the end of this page.
            </p>
        @endif

        <p class="muted">You can review and revoke each app under <em>Connected apps</em> on the setup page at any time.</p>
    </div>

    {{-- 3. Setup per assistant --}}
    <div class="card">
        <h2>Connect an AI assistant</h2>
        <p>Your connector URL is:</p>
        <code class="url">{{ $guide['connector_url'] }}</code>

        <h3>Remote connector (Claude, ChatGPT and similar)</h3>
        <ol>
            <li>Open the assistant's connector settings and choose to add a custom connector.</li>
            <li>Paste the connector URL above. Use <code>https://</code> exactly as shown — no trailing path, no query string.</li>
            <li>The assistant opens this marketplace's sign-in. Sign in as your vendor account.</li>
            <li>On the approval screen, check the extra access you want (for example stock updates), then allow it.</li>
            <li>The app appears under <em>Connected apps</em> and can start reading your store.</li>
        </ol>
        <p class="alert alert-warn">
            Your assistant may show a standard warning for a custom or unpublished connector. That is expected: this connector is hosted by this marketplace, not by the assistant vendor.
        </p>

        <div class="grid">
            <div class="mode">
                <h3>Claude</h3>
                <p class="muted">Add the connector URL as a custom connector. No Client ID or secret is needed; Claude registers itself and uses the sign-in flow above.</p>
            </div>
            <div class="mode">
                <h3>ChatGPT</h3>
                <p class="muted">Add the connector URL as a custom connector in developer-mode settings. ChatGPT registers itself and asks you to approve access the same way.</p>
            </div>
            <div class="mode">
                <h3>Gemini</h3>
                <p class="muted">If the connector UI asks for a Client ID, Client secret and redirect URI instead of a bare URL, generate <em>Connector credentials</em> on the setup page and register a redirect URI the setup page lists. A secret is shown once.</p>
            </div>
        </div>

        @if (! empty($guide['suggested_redirect_uris']))
            <h3>Redirect URIs this server accepts</h3>
            <p class="muted">Register the one your connector shows you, exactly as shown, including any path. At most {{ $guide['max_redirect_uris'] }} per credential. Loopback URIs such as <code>http://127.0.0.1:PORT/callback</code> are also accepted for local clients.</p>
            <ul>
                @foreach ($guide['suggested_redirect_uris'] as $uri)
                    <li><code>{{ $uri }}</code></li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- 4. Real things to ask --}}
    <div class="card">
        <h2>What you can ask an assistant</h2>
        <p class="muted">Each row lists the tool the assistant calls and the scope it needs. With only <code>{{ $guide['default_scope'] }}</code>, the read rows work and every write row asks you to reconnect with the matching scope.</p>
        <table>
            <thead>
            <tr>
                <th>Ask</th>
                <th>Tool</th>
                <th>Scope</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td>"Summarise the last 30 days: orders, revenue and low stock."</td>
                <td><code>vendor_get_summary</code></td>
                <td><span class="tag tag-default">{{ $guide['default_scope'] }}</span></td>
            </tr>
            <tr>
                <td>"Which of my products are out of stock?"</td>
                <td><code>vendor_list_products</code> with <code>stock_status=out_of_stock</code></td>
                <td><span class="tag tag-default">{{ $guide['default_scope'] }}</span></td>
            </tr>
            <tr>
                <td>"Show the variations and price of product 128."</td>
                <td><code>vendor_get_product</code> with <code>id=128</code></td>
                <td><span class="tag tag-default">{{ $guide['default_scope'] }}</span></td>
            </tr>
            <tr>
                <td>"Show orders placed between 2026-11-01 and 2026-11-07."</td>
                <td><code>vendor_list_orders</code> with a date range</td>
                <td><span class="tag tag-default">{{ $guide['default_scope'] }}</span></td>
            </tr>
            <tr>
                <td>"Where is order 4521 and who do I ship it to?"</td>
                <td><code>vendor_get_order</code> with <code>id=4521</code></td>
                <td><span class="tag tag-default">{{ $guide['default_scope'] }}</span></td>
            </tr>
            <tr>
                <td>"Create a draft product called 'Cotton Panjabi' at 1450 BDT."</td>
                <td><code>vendor_create_product</code> with <code>status=draft</code></td>
                <td><span class="tag">vendor:products</span></td>
            </tr>
            <tr>
                <td>"Put product 128 on sale at 1190 BDT until 30 November."</td>
                <td><code>vendor_update_pricing</code></td>
                <td><span class="tag">vendor:products</span></td>
            </tr>
            <tr>
                <td>"Set product 128 to 40 units in stock."</td>
                <td><code>vendor_update_inventory</code> with <code>quantity=40</code></td>
                <td><span class="tag">vendor:inventory</span></td>
            </tr>
            <tr>
                <td>"Mark order 4521 as delivered, tracking ABC123 with Pathao."</td>
                <td><code>vendor_update_shipment</code></td>
                <td><span class="tag">vendor:orders</span></td>
            </tr>
            <tr>
                <td>"What did I earn last month, and where is my withdrawal?"</td>
                <td><code>vendor_list_revenues</code>, <code>vendor_list_withdrawals</code></td>
                <td><span class="tag tag-never">Not available via OAuth</span></td>
            </tr>
            </tbody>
        </table>
        <p class="muted" style="margin-top:12px">Deleting a product or a variation always needs an explicit confirmation from you; an assistant cannot set it on its own. Revenue, withdrawal and store-profile actions need the manual token described below.</p>
    </div>

    {{-- 5. Advanced, clearly separate from normal vendor setup --}}
    <details>
        <summary>Advanced / Local: the manual token and the local MCP server</summary>
        <p class="alert alert-info">
            This section is not part of normal vendor setup. Use it only for the local <code>vendora-vendor-mcp</code> server or a command-line client that cannot use the browser sign-in above.
        </p>

        <h3>Local server environment</h3>
        <pre>VENDORA_VENDOR_API_URL={{ $guide['connector_url'] }}
VENDORA_VENDOR_API_TOKEN=&lt;token from the setup page&gt;
VENDORA_VENDOR_MCP_SERVER=vendora-vendor-mcp</pre>
        <p class="muted">The local server listens on loopback and forwards each tool call to this marketplace with your token. A local callback on <code>http://127.0.0.1</code> is accepted by the connector flow too, which is what a native client that listens on an ephemeral port uses.</p>

        <h3>What a manual token can do</h3>
        <p class="muted">A manual token is granted the abilities you tick when you generate it, so it can also carry <code>vendor:write</code> (store profile edits) and <code>vendor:payouts</code> (revenue and withdrawal reads, withdrawal requests). Generate the narrowest token that does the job, and revoke it from the setup page when you are done.</p>
        <p class="muted">Wildcard tokens are rejected by the API, and an ability you did not grant simply hides the matching tools from the assistant.</p>

        <p><a class="back" href="{{ $guide['setup_url'] }}">Generate or revoke a token on the MCP setup page</a></p>
    </details>

    <p class="muted">Scopes, redirect URIs and token lifetimes on this page are read from this marketplace's live OAuth settings.</p>
</div>
</body>
</html>
