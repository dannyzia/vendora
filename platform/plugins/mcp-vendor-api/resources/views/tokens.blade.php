<!DOCTYPE html>
<html lang="en">
@php
    $url = (string) $payload['connector']['url'];
    $serverName = 'shugomall';

    $cursorJson = json_encode(
        ['mcpServers' => [$serverName => ['url' => $url]]],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );

    $vscodeJson = json_encode(
        ['servers' => [$serverName => ['type' => 'http', 'url' => $url]]],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    );

    $claudeCodeCommand = 'claude mcp add --transport http '.$serverName.' '.$url;
@endphp
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connect your AI assistant</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; background: #f4f6f9; color: #1f2937;
            font: 15px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
        .wrap { max-width: 880px; margin: 0 auto; display: grid; gap: 18px; }
        h1 { margin: 0; font-size: 24px; }
        h2 { margin: 0 0 12px; font-size: 18px; }
        h3 { margin: 18px 0 8px; font-size: 14px; }
        p { margin: 0 0 10px; }
        ol, ul { margin: 0 0 10px; padding-left: 20px; }
        li { margin-bottom: 6px; }
        .muted { color: #6b7280; font-size: 13px; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 20px; scroll-margin-top: 16px; }
        .card-head { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: baseline; }
        .card-head h2 { margin: 0 0 4px; }
        .alert { border-radius: 10px; padding: 14px 16px; font-size: 14px; }
        .alert-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        .alert-warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
        .alert-token { background: #eff6ff; border: 1px solid #bfdbfe; }
        .alert-info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; }
        code, pre { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 13px; }
        pre { background: #111827; color: #e5e7eb; padding: 14px; border-radius: 8px; overflow-x: auto; margin: 0 0 8px; }
        .token-value { display: block; margin-top: 8px; padding: 10px 12px; background: #111827; color: #f9fafb;
            border-radius: 8px; word-break: break-all; }
        .url-box { display: flex; flex-wrap: wrap; gap: 8px; align-items: stretch; }
        .url-box code { flex: 1 1 320px; display: block; padding: 11px 12px; background: #f9fafb;
            border: 1px solid #e5e7eb; border-radius: 8px; word-break: break-all; font-size: 14px; }
        .url-big code { font-size: 15px; border-color: #93c5fd; background: #eff6ff; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 9px 8px; border-bottom: 1px solid #eef1f5; vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        .fields td:first-child { width: 34%; font-weight: 600; }
        .fields .val { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .fields .val code { padding: 3px 7px; background: #f3f4f6; border-radius: 6px; word-break: break-all; }
        .fields .leave { color: #6b7280; }
        .row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        button { border: 0; border-radius: 8px; padding: 10px 16px; font: inherit; cursor: pointer; }
        button.small { padding: 5px 10px; font-size: 13px; }
        .primary { background: #2563eb; color: #fff; }
        .danger { background: #fee2e2; color: #991b1b; }
        .ghost { background: #f3f4f6; color: #374151; }
        .nav { display: flex; flex-wrap: wrap; gap: 8px; }
        .nav a { display: inline-block; padding: 8px 14px; border-radius: 8px; background: #fff; border: 1px solid #d1d5db;
            color: #1f2937; text-decoration: none; font-weight: 600; font-size: 14px; }
        .nav a:hover { background: #eff6ff; border-color: #93c5fd; }
        a:focus-visible, button:focus-visible, input:focus-visible, textarea:focus-visible, summary:focus-visible {
            outline: 3px solid #2563eb; outline-offset: 2px; }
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
        .copied { color: #047857; font-size: 12px; }
        .guide-link { display: inline-block; margin-top: 8px; color: #2563eb; font-size: 14px; }
        .sub { border-top: 1px solid #eef1f5; margin-top: 18px; padding-top: 4px; }
        .never { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 12px 14px; font-size: 14px; }
        @media (max-width: 560px) { dl { grid-template-columns: 1fr; } .fields td:first-child { width: auto; } }
    </style>
</head>
<body>
<div class="wrap">
    <div>
        <h1>Connect your AI assistant to your store</h1>
        <p class="muted">Everything here is scoped to {{ $payload['store']['name'] ?? 'your store' }} only. You do not need to edit any file or install anything for Claude, ChatGPT or Gemini.</p>
        <a class="guide-link" href="{{ route('mcp-vendor-api.vendor.guide') }}">Read the Vendor MCP guide: what each app can access &rarr;</a>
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
            <strong>Copy these connector credentials now. The client secret will not be shown again.</strong>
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
            <strong>Copy this token now. It will not be shown again.</strong>
            <code class="token-value">{{ session('mcp_plain_token') }}</code>
        </div>
    @endif

    @unless ($payload['access']['allowed'])
        <div class="alert alert-error">
            {{ $payload['access']['message'] }}
            <span class="muted">({{ $payload['access']['code'] }} / {{ $payload['access']['reason'] }})</span>
        </div>
    @endunless

    {{-- Step 1: the one value every app needs --}}
    <div class="card url-big" id="url">
        <div class="card-head">
            <h2>Step 1. Copy your connector URL</h2>
            <span class="copied" data-copied-for="connector-url" hidden>Copied</span>
        </div>
        <p>This one address is all you need. Every app below asks for it.</p>
        <div class="url-box">
            <code id="connector-url">{{ $url }}</code>
            <button type="button" class="primary" data-copy="{{ $url }}" data-copied-for="connector-url">Copy URL</button>
        </div>
        <p class="muted" style="margin-top:12px">Step 2: pick your app.</p>
        <div class="nav">
            <a href="#claude">Claude (Desktop or web)</a>
            <a href="#chatgpt">ChatGPT</a>
            <a href="#gemini">Gemini</a>
            <a href="#ide">IDE / code editor</a>
        </div>
        <div class="never" style="margin-top:14px">
            <strong>Never paste an API token into Claude, ChatGPT or Gemini.</strong> They will not ask for one. You sign in with your normal vendor account in a pop-up window, and approve the access there.
        </div>
    </div>

    {{-- Claude --}}
    <div class="card" id="claude">
        <h2>Claude (Desktop app or claude.ai)</h2>
        <p class="muted">The screen is called <strong>Add custom connector</strong>. It has two fields. Do not edit <code>claude_desktop_config.json</code>.</p>
        <table class="fields">
            <tbody>
            <tr>
                <td>Name</td>
                <td>
                    <div class="val">
                        <code>ShugoMall</code>
                        <button type="button" class="ghost small" data-copy="ShugoMall" data-copied-for="claude-name">Copy</button>
                        <span class="copied" data-copied-for="claude-name" hidden>Copied</span>
                    </div>
                    <span class="muted">Any name you like. It only appears in your connectors list.</span>
                </td>
            </tr>
            <tr>
                <td>MCP server URL</td>
                <td>
                    <div class="val">
                        <code>{{ $url }}</code>
                        <button type="button" class="ghost small" data-copy="{{ $url }}" data-copied-for="claude-url">Copy</button>
                        <span class="copied" data-copied-for="claude-url" hidden>Copied</span>
                    </div>
                </td>
            </tr>
            <tr>
                <td>Client ID / Client secret (if you see them)</td>
                <td class="leave">Leave empty.</td>
            </tr>
            </tbody>
        </table>
        <h3>What to do</h3>
        <ol>
            <li>In Claude, open your <strong>Connectors</strong> and choose <strong>Add custom connector</strong>.</li>
            <li>Fill in the two fields above and click <strong>Continue</strong>.</li>
            <li>A sign-in window opens on this website. Sign in with your vendor account.</li>
            <li>Choose the access you want to give (start with read-only) and click <strong>Approve</strong>.</li>
            <li>Back in Claude, turn the connector on for your chat, then ask: <em>"Show my store summary."</em></li>
        </ol>
    </div>

    {{-- ChatGPT --}}
    <div class="card" id="chatgpt">
        <h2>ChatGPT</h2>
        <p class="muted">The screen is called <strong>Add custom MCP server</strong>. If you do not see it, your ChatGPT plan or workspace does not allow custom MCP servers. Nothing on this page can change that.</p>
        <table class="fields">
            <tbody>
            <tr>
                <td>Name</td>
                <td>
                    <div class="val">
                        <code>ShugoMall</code>
                        <button type="button" class="ghost small" data-copy="ShugoMall" data-copied-for="gpt-name">Copy</button>
                        <span class="copied" data-copied-for="gpt-name" hidden>Copied</span>
                    </div>
                </td>
            </tr>
            <tr>
                <td>Description (optional)</td>
                <td>
                    <div class="val">
                        <code>Manage my ShugoMall store</code>
                        <button type="button" class="ghost small" data-copy="Manage my ShugoMall store" data-copied-for="gpt-desc">Copy</button>
                        <span class="copied" data-copied-for="gpt-desc" hidden>Copied</span>
                    </div>
                </td>
            </tr>
            <tr>
                <td>Connection</td>
                <td>Choose <strong>Server URL</strong> (not Tunnel).</td>
            </tr>
            <tr>
                <td>Server URL</td>
                <td>
                    <div class="val">
                        <code>{{ $url }}</code>
                        <button type="button" class="ghost small" data-copy="{{ $url }}" data-copied-for="gpt-url">Copy</button>
                        <span class="copied" data-copied-for="gpt-url" hidden>Copied</span>
                    </div>
                </td>
            </tr>
            <tr>
                <td>Authentication</td>
                <td>Keep <strong>OAuth</strong>. Do not change it.</td>
            </tr>
            <tr>
                <td>Advanced OAuth settings</td>
                <td class="leave">Leave closed. ChatGPT fills these in by itself.</td>
            </tr>
            </tbody>
        </table>
        <h3>What to do</h3>
        <ol>
            <li>Fill in the fields above.</li>
            <li>Tick <strong>I understand and want to continue</strong>. ChatGPT shows this for every custom server.</li>
            <li>Click <strong>Create</strong>. A sign-in window opens on this website.</li>
            <li>Sign in with your vendor account, choose the access you want to give, and click <strong>Approve</strong>.</li>
        </ol>
    </div>

    {{-- Gemini --}}
    <div class="card" id="gemini">
        <h2>Gemini</h2>
        <p class="muted">The screen is called <strong>Connect to an MCP server</strong>.</p>
        <table class="fields">
            <tbody>
            <tr>
                <td>MCP Server URL</td>
                <td>
                    <div class="val">
                        <code>{{ $url }}</code>
                        <button type="button" class="ghost small" data-copy="{{ $url }}" data-copied-for="gem-url">Copy</button>
                        <span class="copied" data-copied-for="gem-url" hidden>Copied</span>
                    </div>
                </td>
            </tr>
            <tr>
                <td>Additional settings: Client ID and Client secret</td>
                <td>
                    <strong>Try it empty first.</strong> Click <strong>Next</strong>. Only if Gemini says it needs a Client ID and Client secret, follow "If Gemini asks for credentials" below.
                </td>
            </tr>
            </tbody>
        </table>
        <h3>What to do</h3>
        <ol>
            <li>Paste the URL and click <strong>Next</strong>.</li>
            <li>A sign-in window opens on this website. Sign in with your vendor account.</li>
            <li>Choose the access you want to give and click <strong>Approve</strong>.</li>
        </ol>

        <div class="sub">
            <h3>If Gemini asks for credentials</h3>
            <ol>
                <li>Gemini shows a <strong>redirect URI</strong> (also called a callback URL). Copy it.</li>
                <li>Scroll to <a href="#credentials">Connector credentials</a> on this page. Paste that redirect URI and click <strong>Generate credentials</strong>.</li>
                <li>Copy the <strong>Client ID</strong> and <strong>Client secret</strong> into the two Gemini fields. The secret is shown only once.</li>
            </ol>
        </div>
    </div>

    {{-- IDEs --}}
    <div class="card" id="ide">
        <h2>IDE or code editor</h2>
        <p class="muted">Use the same connector URL. Your editor opens a browser window the first time so you can sign in and approve. You do not paste a token.</p>

        <h3>Claude Code</h3>
        <p>Run this once in your terminal, then type <code>/mcp</code> inside Claude Code, choose <code>{{ $serverName }}</code> and select <strong>Authenticate</strong>.</p>
        <pre id="snippet-claude-code">{{ $claudeCodeCommand }}</pre>
        <button type="button" class="ghost small" data-copy-target="#snippet-claude-code" data-copied-for="snip-cc">Copy command</button>
        <span class="copied" data-copied-for="snip-cc" hidden>Copied</span>

        <h3>Cursor</h3>
        <p>Add this to <code>~/.cursor/mcp.json</code> (Windows: <code>%USERPROFILE%\.cursor\mcp.json</code>), or paste the URL under <strong>Settings &rarr; MCP</strong>. Then click <strong>Connect</strong> next to <code>{{ $serverName }}</code>.</p>
        <pre id="snippet-cursor">{{ $cursorJson }}</pre>
        <button type="button" class="ghost small" data-copy-target="#snippet-cursor" data-copied-for="snip-cursor">Copy config</button>
        <span class="copied" data-copied-for="snip-cursor" hidden>Copied</span>

        <h3>VS Code</h3>
        <p>Add this to <code>.vscode/mcp.json</code> in your project. Click <strong>Start</strong> above the entry and approve the sign-in.</p>
        <pre id="snippet-vscode">{{ $vscodeJson }}</pre>
        <button type="button" class="ghost small" data-copy-target="#snippet-vscode" data-copied-for="snip-vscode">Copy config</button>
        <span class="copied" data-copied-for="snip-vscode" hidden>Copied</span>

        <h3>Any other editor or MCP client</h3>
        <p>Find the option for a <strong>remote MCP server</strong> (also called <em>Streamable HTTP</em> or <em>HTTP</em>). Enter the connector URL and choose <strong>OAuth</strong> as the sign-in method. Do not choose "API key" or "Bearer token".</p>
        <p class="muted">Only clients that run a local program (stdio) need a token. That is covered under "Advanced" at the bottom of this page.</p>
    </div>

    {{-- Help --}}
    <div class="card">
        <h2>If something goes wrong</h2>
        <table class="fields">
            <tbody>
            <tr>
                <td>The app warns that the connector is "custom" or "unverified"</td>
                <td>This is normal. This connector is hosted by this marketplace, not by the app's maker. Continue only if you opened it from this page.</td>
            </tr>
            <tr>
                <td>The sign-in window asks for a password</td>
                <td>Use the same email and password you use for your vendor account on this website.</td>
            </tr>
            <tr>
                <td>The window says "not allowed" or "redirect error"</td>
                <td>The app uses an address this site does not know yet. Send us the app name and a screenshot.</td>
            </tr>
            <tr>
                <td>I want to stop an app</td>
                <td>Go to <a href="#connections">Connected apps</a> below and click <strong>Revoke</strong>. It stops working right away.</td>
            </tr>
            </tbody>
        </table>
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

    {{-- Connected apps --}}
    <div class="card" id="connections">
        <h2>Connected apps</h2>
        <p class="muted">Apps you approved on the sign-in screen. Revoking one disconnects it right away. It has to be approved again before it can read anything.</p>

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

    {{-- Connector credentials: only when an app asks for them --}}
    <div class="card" id="credentials">
        <h2>Connector credentials (only if an app asks for them)</h2>
        <p class="muted">Claude and ChatGPT do not need this. Use it only when an app shows <strong>Client ID</strong> and <strong>Client secret</strong> fields that it will not fill in by itself.</p>

        <h3>Redirect URIs</h3>
        <p class="muted">The app tells you which redirect URI to use. Paste it in the box below. These are the addresses this site already recognises:</p>
        <ul>
            @forelse ($payload['client']['suggested_redirect_uris'] as $uri)
                <li>
                    <code>{{ $uri }}</code>
                    <button type="button" class="ghost small" data-copy="{{ $uri }}" data-copied-for="uri-{{ $loop->index }}">Copy</button>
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

    {{-- Advanced: manual token for local stdio / CLI clients --}}
    <details id="advanced">
        <summary>Advanced: manual token for programs that run on your own computer</summary>
        <p class="muted">Only for developers running the local <code>vendora-vendor-mcp</code> program (stdio) or a command-line client. Claude, ChatGPT, Gemini and the editors above do not use this.</p>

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
        var button = event.target.closest('[data-copy], [data-copy-target]');
        if (!button) {
            return;
        }

        var value = button.getAttribute('data-copy');
        var targetSelector = button.getAttribute('data-copy-target');

        if (value === null && targetSelector) {
            var target = document.querySelector(targetSelector);
            value = target ? target.textContent : '';
        }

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
