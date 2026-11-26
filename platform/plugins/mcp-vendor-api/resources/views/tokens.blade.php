<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MCP API setup</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; background: #f4f6f9; color: #1f2937;
            font: 15px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
        .wrap { max-width: 880px; margin: 0 auto; display: grid; gap: 18px; }
        h1 { margin: 0; font-size: 24px; }
        h2 { margin: 0 0 12px; font-size: 16px; }
        h3 { margin: 18px 0 8px; font-size: 14px; }
        p { margin: 0 0 10px; }
        ol, ul { margin: 0 0 10px; padding-left: 20px; }
        li { margin-bottom: 4px; }
        .muted { color: #6b7280; font-size: 13px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 20px; }
        .card-head { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: baseline; }
        .card-head h2 { margin: 0 0 4px; }
        .alert { border-radius: 10px; padding: 14px 16px; font-size: 14px; }
        .alert-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .alert-warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
        .alert-token { background: #eff6ff; border: 1px solid #bfdbfe; }
        code, pre { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; }
        pre { background: #111827; color: #e5e7eb; padding: 14px; border-radius: 8px; overflow-x: auto; }
        .token-value { display: block; margin-top: 8px; padding: 10px 12px; background: #111827; color: #f9fafb;
            border-radius: 8px; word-break: break-all; }
        .url-box { display: flex; flex-wrap: wrap; gap: 8px; align-items: stretch; }
        .url-box code { flex: 1 1 320px; display: block; padding: 11px 12px; background: #f9fafb;
            border: 1px solid #e5e7eb; border-radius: 8px; word-break: break-all; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 9px 8px; border-bottom: 1px solid #eef1f5; vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        .row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        button { border: 0; border-radius: 8px; padding: 10px 16px; font: inherit; cursor: pointer; }
        .primary { background: #2563eb; color: #fff; }
        .danger { background: #fee2e2; color: #991b1b; }
        .ghost { background: #f3f4f6; color: #374151; }
        label { font-size: 13px; color: #374151; display: inline-flex; gap: 6px; align-items: center; }
        input[type="text"], input[type="number"], textarea { padding: 8px 10px; border: 1px solid #d1d5db;
            border-radius: 8px; font: inherit; width: 100%; }
        textarea { min-height: 76px; resize: vertical; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; }
        .grid2 { display: grid; gap: 10px; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
        dl { display: grid; grid-template-columns: 140px 1fr; gap: 6px 12px; margin: 0; font-size: 14px; }
        dt { color: #6b7280; }
        dd { margin: 0; }
        details { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 18px 20px; }
        details > summary { cursor: pointer; font-weight: 600; }
        details[open] > summary { margin-bottom: 14px; }
        .stack { display: grid; gap: 14px; margin-top: 14px; }
        .copied { color: #047857; font-size: 12px; }
        .guide-link { display: inline-block; margin-top: 8px; color: #2563eb; font-size: 14px; }
    </style>
</head>
<body>
<div class="wrap">
    <div>
        <h1>MCP API setup</h1>
        <p class="muted">Connect an AI assistant to your store. Everything here is scoped to {{ $payload['store']['name'] ?? 'your store' }} only.</p>
        <a class="guide-link" href="{{ route('mcp-vendor-api.vendor.guide') }}">Read the Vendor MCP guide: what each app can access and how to connect one &rarr;</a>
    </div>

    @if (session('status'))
        <div class="alert alert-ok">{{ session('status') }}</div>
    @endif

    @if (session('error_msg'))
        <div class="alert alert-error">{{ session('error_msg') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <ul style="margin:0;padding-left:18px">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('mcp_client_credentials'))
        <div class="alert alert-token">
            <strong>Copy these connector credentials now — the client secret will not be shown again.</strong>
            <dl style="margin-top:10px">
                <dt>Client ID</dt>
                <dd><code>{{ session('mcp_client_credentials.client_id') }}</code></dd>
                <dt>Client secret</dt>
                <dd><code>{{ session('mcp_client_credentials.client_secret') }}</code></dd>
            </dl>
        </div>
    @endif

    @if (session('mcp_plain_token'))
        <div class="alert alert-token">
            <strong>Copy this token now — it will not be shown again.</strong>
            <code class="token-value">{{ session('mcp_plain_token') }}</code>
        </div>
    @endif

    @unless ($payload['access']['allowed'])
        <div class="alert alert-error">
            {{ $payload['access']['message'] }}
            <span class="muted">({{ $payload['access']['code'] }} / {{ $payload['access']['reason'] }})</span>
        </div>
    @endunless

    {{-- Card 1: the URL a connector is pointed at --}}
    <div class="card">
        <div class="card-head">
            <h2>Connector URL</h2>
            <span class="copied" data-copied-for="connector-url" hidden>Copied</span>
        </div>
        <p class="muted">This is the address of your store's MCP server. Paste it into your AI assistant's "add connector" screen.</p>
        <div class="url-box">
            <code id="connector-url">{{ $payload['connector']['url'] }}</code>
            <button type="button" class="primary" data-copy="{{ $payload['connector']['url'] }}" data-copied-for="connector-url">Copy URL</button>
        </div>

        <h3>How to connect</h3>
        <ol>
            @foreach ($payload['connector']['steps'] as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>

        <p class="alert alert-warn" style="margin-top:12px">{{ $payload['connector']['warning'] }}</p>

        <dl style="margin-top:14px">
            <dt>Vendor</dt>
            <dd>{{ $payload['vendor']['name'] }} &lt;{{ $payload['vendor']['email'] }}&gt;</dd>
            <dt>Store</dt>
            <dd>{{ $payload['store']['name'] ?? '—' }} ({{ $payload['store']['status'] ?? '—' }})</dd>
            <dt>Subscription</dt>
            <dd>{{ ucfirst(str_replace('_', ' ', $payload['subscription']['state'])) }}@if ($payload['subscription']['ends_at']) · ends {{ $payload['subscription']['ends_at'] }}@endif</dd>
        </dl>
    </div>

    {{-- Card 2: only for connectors that want their own client credentials --}}
    <div class="card">
        <h2>Connector credentials</h2>
        <p class="muted">Only if your AI app asks for a <strong>Client ID</strong> and <strong>Client secret</strong>. Most assistants register themselves automatically and need nothing here.</p>

        <h3>Redirect URIs to register</h3>
        <p class="muted">If the connector UI asks for a redirect / callback URI, use the one that matches your app. Register it exactly as shown, including any path.</p>
        <ul>
            @forelse ($payload['client']['suggested_redirect_uris'] as $uri)
                <li>
                    <code>{{ $uri }}</code>
                    <button type="button" class="ghost" data-copy="{{ $uri }}" data-copied-for="uri-{{ $loop->index }}">Copy</button>
                    <span class="copied" data-copied-for="uri-{{ $loop->index }}" hidden>Copied</span>
                </li>
            @empty
                <li class="muted">No https callbacks are configured for this installation. A loopback URI such as <code>http://127.0.0.1:PORT/callback</code> is also accepted.</li>
            @endforelse
        </ul>

        @if (! empty($payload['client']['credentials']))
            <h3>Your credentials</h3>
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Client ID</th>
                    <th>Redirect URIs</th>
                    <th>Created</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($payload['client']['credentials'] as $credential)
                    <tr>
                        <td>{{ $credential['name'] }}</td>
                        <td><code>{{ $credential['client_id'] }}</code></td>
                        <td><span class="muted">{{ implode(', ', $credential['redirect_uris']) }}</span></td>
                        <td><span class="muted">{{ $credential['created_at'] ?: '—' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        <form method="POST" action="{{ route('mcp-vendor-api.vendor.credentials.store') }}" style="margin-top:16px">
            @csrf
            <div class="grid2" style="margin-bottom:10px">
                <div>
                    <label for="client-name">Credential name</label>
                    <input id="client-name" type="text" name="name" maxlength="120" value="{{ old('name', 'MCP connector') }}">
                </div>
            </div>
            <label for="client-redirects">Redirect URIs, one per line (max {{ $payload['client']['max_redirect_uris'] }})</label>
            <textarea id="client-redirects" name="redirect_uris" style="margin:6px 0 12px">{{ old('redirect_uris', $payload['client']['suggested_redirect_uris'][0] ?? '') }}</textarea>
            <button class="primary" type="submit" @disabled(! $payload['access']['allowed'])>
                {{ empty($payload['client']['credentials']) ? 'Generate credentials' : 'Rotate credentials' }}
            </button>
            @if (! empty($payload['client']['credentials']))
                <p class="muted" style="margin-top:10px">Rotating replaces your current credentials: the old client ID, secret and every app connected with them stop working immediately. The new secret is shown once.</p>
            @endif
        </form>
    </div>

    {{-- Card 3: live grants a vendor can revoke one at a time --}}
    <div class="card">
        <h2>Connected apps</h2>
        <p class="muted">Apps you approved on the consent screen. Revoking one disconnects it right away; it has to be approved again before it can read anything.</p>

        @if (empty($payload['connections']))
            <p class="muted">No app is connected yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>App</th>
                    <th>Access</th>
                    <th>Connected</th>
                    <th>Last used</th>
                    <th>Grant expires</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($payload['connections'] as $connection)
                    <tr>
                        <td>
                            {{ $connection['client_name'] }}
                            <span class="muted" style="display:block">{{ $connection['client_id'] }}</span>
                        </td>
                        <td><span class="muted">{{ implode(', ', $connection['scopes']) ?: '—' }}</span></td>
                        <td><span class="muted">{{ $connection['connected_at'] ?: '—' }}</span></td>
                        <td><span class="muted">{{ $connection['last_used_at'] ?: 'never' }}</span></td>
                        <td><span class="muted">{{ $connection['expires_at'] ?: 'no expiry' }}</span></td>
                        <td>
                            <form method="POST" action="{{ route('mcp-vendor-api.vendor.connections.destroy', $connection['family_id']) }}">
                                @csrf
                                @method('DELETE')
                                <button class="danger" type="submit">Revoke</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Advanced: the manual bearer token flow, unchanged, for local and CLI clients --}}
    <details>
        <summary>Advanced: manual token for local or command-line clients</summary>
        <p class="muted">Use this only for the local <code>vendora-vendor-mcp</code> server or a CLI client. Connector-style assistants should use the connector URL above instead.</p>

        <pre>VENDORA_VENDOR_API_URL={{ $payload['setup']['env']['VENDORA_VENDOR_API_URL'] }}
VENDORA_VENDOR_API_TOKEN=&lt;token from below&gt;
VENDORA_VENDOR_MCP_SERVER={{ $payload['setup']['server'] }}</pre>

        <h3>Generate or rotate a token</h3>
        <p class="muted">Generating a token revokes the previous one with the same name. Leave the scopes unticked to grant every permitted scope.</p>
        <form method="POST" action="{{ route('mcp-vendor-api.vendor.tokens.store') }}">
            @csrf
            <div class="grid2" style="margin-bottom:12px">
                <input type="text" name="name" value="{{ old('name', 'vendor-mcp') }}" maxlength="60" aria-label="Token name">
                <input type="number" min="0" max="3650" name="expires_in_days" value="{{ old('expires_in_days', 0) }}" aria-label="Expires in days (0 = never)">
            </div>
            <div class="row" style="margin-bottom:14px">
                @foreach ($payload['setup']['allowed_abilities'] as $ability)
                    <label><input type="checkbox" name="abilities[]" value="{{ $ability }}"> {{ $ability }}</label>
                @endforeach
            </div>
            <button class="primary" type="submit" @disabled(! $payload['access']['allowed'])>Generate token</button>
        </form>

        <h3>Your tokens</h3>
        @if (empty($payload['tokens']))
            <p class="muted">No MCP token yet. Generate one above.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Scopes</th>
                    <th>Created</th>
                    <th>Last used</th>
                    <th>Expires</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($payload['tokens'] as $token)
                    <tr>
                        <td>{{ $token['name'] }}</td>
                        <td><span class="muted">{{ implode(', ', $token['abilities']) ?: '—' }}</span></td>
                        <td><span class="muted">{{ $token['created_at'] ?: '—' }}</span></td>
                        <td><span class="muted">{{ $token['last_used_at'] ?: 'never' }}</span></td>
                        <td>
                            <span class="muted">{{ $token['never_expires'] ? 'never' : $token['expires_at'] }}</span>
                            @if ($token['expired'])<span class="muted"> · expired</span>@endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('mcp-vendor-api.vendor.tokens.destroy', $token['id']) }}">
                                @csrf
                                @method('DELETE')
                                <button class="danger" type="submit">Revoke</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </details>
</div>

<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy]');
        if (!button) {
            return;
        }

        var value = button.getAttribute('data-copy');
        var key = button.getAttribute('data-copied-for') || '';

        var done = function () {
            var notice = document.querySelector('.copied[data-copied-for="' + key + '"]');
            if (!notice) {
                return;
            }
            notice.hidden = false;
            window.setTimeout(function () { notice.hidden = true; }, 2000);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(value).then(done, function () {});
            return;
        }

        var field = document.createElement('textarea');
        field.value = value;
        field.setAttribute('readonly', 'readonly');
        field.style.position = 'fixed';
        field.style.top = '-1000px';
        document.body.appendChild(field);
        field.select();
        try { document.execCommand('copy'); done(); } catch (error) {}
        document.body.removeChild(field);
    });
</script>
</body>
</html>
