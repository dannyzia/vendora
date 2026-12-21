@extends('plugins/marketplace::themes.vendor-dashboard.layouts.master')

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

    $canManage = (bool) $payload['access']['allowed'];
    $storeName = $payload['store']['name'] ?? 'your store';
    $connectedAppsCount = count($payload['connections']);
    $manualTokensCount = count($payload['tokens']);

    $redirectUrisValue = old('redirect_uris', $payload['client']['suggested_redirect_uris'][0] ?? '');
    if (is_array($redirectUrisValue)) {
        $redirectUrisValue = implode("\n", $redirectUrisValue);
    }

    $scopeHelp = [
        'vendor:read' => 'Read store, product, order and subscription data.',
        'vendor:write' => 'Change store data and request withdrawals.',
        'vendor:products' => 'Read and edit products, prices and variations.',
        'vendor:orders' => 'Read orders and manage shipments, cancellations, returns, address and cash on delivery.',
        'vendor:inventory' => 'Update stock levels and stock status.',
        'vendor:payouts' => 'Read revenue and withdrawals, and request payouts.',
    ];
@endphp

@push('header')
    <style>
        /* Long connector URLs and JSON snippets must wrap inside their card instead of
           pushing the dashboard sideways. */
        .mcp-setup code,
        .mcp-setup pre {
            white-space: pre-wrap;
            word-break: break-word;
        }

        .mcp-setup pre {
            margin-bottom: 0;
        }

        .mcp-setup .mcp-field-table td:first-child,
        .mcp-setup .mcp-field-table th:first-child {
            width: 34%;
            font-weight: 600;
        }

        /* These tables hold long machine strings (scope lists, ISO timestamps, redirect
           URIs). Let them wrap so the Revoke button stays inside the card instead of
           being pushed off the page. */
        .mcp-setup .mcp-setup-table td,
        .mcp-setup .mcp-setup-table th {
            white-space: normal;
            vertical-align: middle;
        }

        .mcp-setup .mcp-setup-table td:last-child,
        .mcp-setup .mcp-setup-table th:last-child {
            width: 1%;
            white-space: nowrap;
        }
    </style>
@endpush

@section('content')
    <div class="mcp-setup">
        <x-core::card class="mb-3">
            <x-core::card.header>
                <x-core::card.title>Vendor MCP</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <p class="text-muted">Connect your store to an AI assistant.</p>

                <x-core::datagrid>
                    <x-core::datagrid.item>
                        <x-slot:title>Store</x-slot:title>
                        {{ $storeName }}
                    </x-core::datagrid.item>
                    <x-core::datagrid.item>
                        <x-slot:title>MCP access</x-slot:title>
                        <span class="badge {{ $canManage ? 'bg-success-lt' : 'bg-danger-lt' }}">
                            {{ $canManage ? 'Allowed' : 'Restricted' }}
                        </span>
                    </x-core::datagrid.item>
                    <x-core::datagrid.item>
                        <x-slot:title>Connected apps</x-slot:title>
                        {{ $connectedAppsCount }}
                    </x-core::datagrid.item>
                    <x-core::datagrid.item>
                        <x-slot:title>Manual tokens</x-slot:title>
                        {{ $manualTokensCount }}
                    </x-core::datagrid.item>
                </x-core::datagrid>

                <x-core::button
                    tag="a"
                    color="primary"
                    icon="ti ti-book"
                    class="mt-3"
                    :href="route('mcp-vendor-api.vendor.guide')"
                >
                    Read the Vendor MCP guide: what each app can access
                </x-core::button>
            </x-core::card.body>
        </x-core::card>

        @if (session('mcp_client_credentials'))
            <x-core::alert
                type="warning"
                title="Copy these connector credentials now. The client secret will not be shown again."
            >
                <x-core::datagrid class="mt-2">
                    <x-core::datagrid.item>
                        <x-slot:title>Client ID</x-slot:title>
                        <code>{{ session('mcp_client_credentials.client_id') }}</code>
                        <x-core::copy :copyable-state="session('mcp_client_credentials.client_id')" class="ms-1" />
                    </x-core::datagrid.item>
                    <x-core::datagrid.item>
                        <x-slot:title>Client secret</x-slot:title>
                        <code>{{ session('mcp_client_credentials.client_secret') }}</code>
                        <x-core::copy :copyable-state="session('mcp_client_credentials.client_secret')" class="ms-1" />
                    </x-core::datagrid.item>
                </x-core::datagrid>
            </x-core::alert>
        @endif

        @if (session('mcp_plain_token'))
            <x-core::alert
                type="warning"
                title="Copy this token now. It will not be shown again."
            >
                <div class="mt-2">
                    <code>{{ session('mcp_plain_token') }}</code>
                    <x-core::copy :copyable-state="session('mcp_plain_token')" class="ms-1" />
                </div>
            </x-core::alert>
        @endif

        @unless ($payload['access']['allowed'])
            <x-core::alert type="danger">
                {{ $payload['access']['message'] }}
                <span class="text-muted">({{ $payload['access']['code'] }} / {{ $payload['access']['reason'] }})</span>
            </x-core::alert>
        @endunless

        <x-core::card class="mb-3" id="endpoint">
            <x-core::card.header>
                <x-core::card.title>MCP endpoint</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <p class="text-muted">Use this address in your AI assistant. Every app below uses the same endpoint.</p>

                <div class="mb-0">
                    <x-core::form.text-input
                        id="connector-url"
                        name="connector_url"
                        :value="$url"
                        readonly
                        :input-group="true"
                        wrapper-class="mb-0"
                    >
                        <x-slot:append>
                            <x-core::copy :copyable-state="$url" class="input-group-text" />
                        </x-slot:append>
                    </x-core::form.text-input>
                </div>
            </x-core::card.body>
        </x-core::card>

        <x-core::alert type="danger" class="mb-3">
            <strong>Never paste an API token into Claude, ChatGPT or Gemini.</strong>
            They will not ask for one. You sign in with your normal vendor account in a pop-up window, and
            approve the access there.
        </x-core::alert>

        <x-core::card class="mb-3">
            <x-core::card.body>
                <details>
                    <summary class="fw-semibold">Set up an AI assistant</summary>
                    <div class="mt-3">
                        <p class="text-muted">Choose your app for short setup steps.</p>

                        <x-core::tab>
                    <x-core::tab.item id="claude" label="Claude (Desktop app or claude.ai)" :is-active="true" />
                    <x-core::tab.item id="chatgpt" label="ChatGPT" />
                    <x-core::tab.item id="gemini" label="Gemini" />
                    <x-core::tab.item id="ide" label="IDE or code editor" />
                </x-core::tab>

                <x-core::tab.content class="pt-3">
                    <x-core::tab.pane id="claude" :is-active="true">
                        <p class="text-muted">
                            The screen is called <strong>Add custom connector</strong>. It has two fields. Do not edit
                            <code>claude_desktop_config.json</code>.
                        </p>

                        <x-core::table class="mcp-field-table" :striped="false" :hover="false">
                            <x-core::table.body>
                            <tr>
                                <td>Name</td>
                                <td>
                                    <code>ShugoMall</code>
                                    <x-core::copy copyable-state="ShugoMall" class="ms-1" />
                                    <div class="text-muted small">Any name you like. It only appears in your connectors list.</div>
                                </td>
                            </tr>
                            <tr>
                                <td>MCP server URL</td>
                                <td>
                                    <code>{{ $url }}</code>
                                    <x-core::copy :copyable-state="$url" class="ms-1" />
                                </td>
                            </tr>
                            <tr>
                                <td>Client ID / Client secret (if you see them)</td>
                                <td class="text-muted">Leave empty.</td>
                            </tr>
                            </x-core::table.body>
                        </x-core::table>

                        <h3 class="mt-4">What to do</h3>
                        <ol class="mb-0">
                            <li>In Claude, open your <strong>Connectors</strong> and choose <strong>Add custom connector</strong>.</li>
                            <li>Fill in the two fields above and click <strong>Continue</strong>.</li>
                            <li>A sign-in window opens on this website. Sign in with your vendor account.</li>
                            <li>Choose the access you want to give (start with read-only) and click <strong>Approve</strong>.</li>
                            <li>Back in Claude, turn the connector on for your chat, then ask: <em>"Show my store summary."</em></li>
                        </ol>
                    </x-core::tab.pane>

                    <x-core::tab.pane id="chatgpt">
                        <p class="text-muted">
                            The screen is called <strong>Add custom MCP server</strong>. If you do not see it, your ChatGPT plan
                            or workspace does not allow custom MCP servers. Nothing on this page can change that.
                        </p>

                        <x-core::table class="mcp-field-table" :striped="false" :hover="false">
                            <x-core::table.body>
                            <tr>
                                <td>Name</td>
                                <td>
                                    <code>ShugoMall</code>
                                    <x-core::copy copyable-state="ShugoMall" class="ms-1" />
                                </td>
                            </tr>
                            <tr>
                                <td>Description (optional)</td>
                                <td>
                                    <code>Manage my ShugoMall store</code>
                                    <x-core::copy copyable-state="Manage my ShugoMall store" class="ms-1" />
                                </td>
                            </tr>
                            <tr>
                                <td>Connection</td>
                                <td>Choose <strong>Server URL</strong> (not Tunnel).</td>
                            </tr>
                            <tr>
                                <td>Server URL</td>
                                <td>
                                    <code>{{ $url }}</code>
                                    <x-core::copy :copyable-state="$url" class="ms-1" />
                                </td>
                            </tr>
                            <tr>
                                <td>Authentication</td>
                                <td>Keep <strong>OAuth</strong>. Do not change it.</td>
                            </tr>
                            <tr>
                                <td>Advanced OAuth settings</td>
                                <td class="text-muted">Leave closed. ChatGPT fills these in by itself.</td>
                            </tr>
                            </x-core::table.body>
                        </x-core::table>

                        <h3 class="mt-4">What to do</h3>
                        <ol class="mb-0">
                            <li>Fill in the fields above.</li>
                            <li>Tick <strong>I understand and want to continue</strong>. ChatGPT shows this for every custom server.</li>
                            <li>Click <strong>Create</strong>. A sign-in window opens on this website.</li>
                            <li>Sign in with your vendor account, choose the access you want to give, and click <strong>Approve</strong>.</li>
                        </ol>
                    </x-core::tab.pane>

                    <x-core::tab.pane id="gemini">
                        <p class="text-muted">The screen is called <strong>Connect to an MCP server</strong>.</p>

                        <x-core::table class="mcp-field-table" :striped="false" :hover="false">
                            <x-core::table.body>
                            <tr>
                                <td>MCP Server URL</td>
                                <td>
                                    <code>{{ $url }}</code>
                                    <x-core::copy :copyable-state="$url" class="ms-1" />
                                </td>
                            </tr>
                            <tr>
                                <td>Additional settings: Client ID and Client secret</td>
                                <td>
                                    <strong>Try it empty first.</strong> Click <strong>Next</strong>. Only if Gemini says it
                                    needs a Client ID and Client secret, follow "If Gemini asks for credentials" below.
                                </td>
                            </tr>
                            </x-core::table.body>
                        </x-core::table>

                        <h3 class="mt-4">What to do</h3>
                        <ol class="mb-0">
                            <li>Paste the URL and click <strong>Next</strong>.</li>
                            <li>A sign-in window opens on this website. Sign in with your vendor account.</li>
                            <li>Choose the access you want to give and click <strong>Approve</strong>.</li>
                        </ol>

                        <h3 class="mt-4">If Gemini asks for credentials</h3>
                        <ol class="mb-0">
                            <li>Gemini shows a <strong>redirect URI</strong> (also called a callback URL). Copy it.</li>
                            <li>Scroll to <a href="#credentials">Connector credentials</a> on this page. Paste that redirect URI and click <strong>Generate credentials</strong>.</li>
                            <li>Copy the <strong>Client ID</strong> and <strong>Client secret</strong> into the two Gemini fields. The secret is shown only once.</li>
                        </ol>
                    </x-core::tab.pane>

                    <x-core::tab.pane id="ide">
                        <p class="text-muted">
                            Use the same connector URL. Your editor opens a browser window the first time so you can sign in
                            and approve. You do not paste a token.
                        </p>

                        <h3>Claude Code</h3>
                        <p class="mb-2">
                            Run this once in your terminal, then type <code>/mcp</code> inside Claude Code, choose
                            <code>{{ $serverName }}</code> and select <strong>Authenticate</strong>.
                        </p>
                        <div class="d-flex align-items-start gap-2">
                            <pre class="bg-dark text-white p-3 rounded small flex-fill">{{ $claudeCodeCommand }}</pre>
                            <x-core::copy :copyable-state="$claudeCodeCommand" class="mt-2" />
                        </div>

                        <h3 class="mt-4">Cursor</h3>
                        <p class="mb-2">
                            Add this to <code>~/.cursor/mcp.json</code> (Windows: <code>%USERPROFILE%\.cursor\mcp.json</code>),
                            or paste the URL under <strong>Settings &rarr; MCP</strong>. Then click <strong>Connect</strong> next
                            to <code>{{ $serverName }}</code>.
                        </p>
                        <div class="d-flex align-items-start gap-2">
                            <pre class="bg-dark text-white p-3 rounded small flex-fill">{{ $cursorJson }}</pre>
                            <x-core::copy :copyable-state="$cursorJson" class="mt-2" />
                        </div>

                        <h3 class="mt-4">VS Code</h3>
                        <p class="mb-2">
                            Add this to <code>.vscode/mcp.json</code> in your project. Click <strong>Start</strong> above the
                            entry and approve the sign-in.
                        </p>
                        <div class="d-flex align-items-start gap-2">
                            <pre class="bg-dark text-white p-3 rounded small flex-fill">{{ $vscodeJson }}</pre>
                            <x-core::copy :copyable-state="$vscodeJson" class="mt-2" />
                        </div>

                        <h3 class="mt-4">Any other editor or MCP client</h3>
                        <p class="mb-0">
                            Find the option for a <strong>remote MCP server</strong> (also called <em>Streamable HTTP</em> or
                            <em>HTTP</em>). Enter the connector URL and choose <strong>OAuth</strong> as the sign-in method. Do
                            not choose "API key" or "Bearer token". Only clients that run a local program (stdio) need a token;
                            that is covered under "Advanced" at the bottom of this page.
                        </p>
                    </x-core::tab.pane>
                        </x-core::tab.content>
                    </div>
                </details>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3" id="connections">
            <x-core::card.header>
                <x-core::card.title>Connected apps</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <p class="text-muted">
                    Apps you approved on the sign-in screen. Revoking one disconnects it right away. It has to be
                    approved again before it can read anything.
                </p>

                @if (empty($payload['connections']))
                    <x-core::empty-state
                        title="No app is connected yet."
                        subtitle="Connect Claude, ChatGPT or Gemini above, then approve the access it asks for."
                    />
                @else
                    <div class="table-responsive">
                        <x-core::table class="mcp-setup-table">
                            <x-core::table.header>
                                <th>App</th>
                                <th>Access</th>
                                <th>Connected</th>
                                <th>Last used</th>
                                <th>Grant expires</th>
                                <th class="text-end"></th>
                            </x-core::table.header>
                            <x-core::table.body>
                            @foreach ($payload['connections'] as $connection)
                                <tr>
                                    <td>
                                        {{ $connection['client_name'] }}
                                        <div class="text-muted small">{{ $connection['client_id'] }}</div>
                                    </td>
                                    <td class="text-muted">{{ implode(', ', $connection['scopes']) ?: '—' }}</td>
                                    <td class="text-muted">{{ $connection['connected_at'] ?: '—' }}</td>
                                    <td class="text-muted">{{ $connection['last_used_at'] ?: 'never' }}</td>
                                    <td class="text-muted">{{ $connection['expires_at'] ?: 'no expiry' }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('mcp-vendor-api.vendor.connections.destroy', $connection['family_id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-core::button type="submit" color="danger" size="sm">Revoke</x-core::button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </x-core::table.body>
                        </x-core::table>
                    </div>
                @endif
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.body>
                <details id="credentials">
                    <summary class="fw-semibold">Connector credentials</summary>
                    <div class="mt-3">
                        <p class="text-muted">
                    Only if an app asks for them. Claude and ChatGPT do not need this. Use it only when an app shows
                    <strong>Client ID</strong> and <strong>Client secret</strong> fields that it will not fill in by
                    itself.
                </p>

                <h3>Redirect URIs</h3>
                <p class="text-muted">
                    The app tells you which redirect URI to use. Paste it in the box below. These are the addresses this
                    site already recognises:
                </p>
                @forelse ($payload['client']['suggested_redirect_uris'] as $uri)
                    <div class="mb-2">
                        <code>{{ $uri }}</code>
                        <x-core::copy :copyable-state="$uri" class="ms-1" />
                    </div>
                @empty
                    <p class="text-muted">
                        No https callbacks are configured for this installation. A loopback URI such as
                        <code>http://127.0.0.1:PORT/callback</code> is also accepted.
                    </p>
                @endforelse

                @if (! empty($payload['client']['credentials']))
                    <h3 class="mt-4">Your credentials</h3>
                    <div class="table-responsive">
                        <x-core::table class="mcp-setup-table">
                            <x-core::table.header>
                                <th>Name</th>
                                <th>Client ID</th>
                                <th>Redirect URIs</th>
                                <th>Created</th>
                            </x-core::table.header>
                            <x-core::table.body>
                            @foreach ($payload['client']['credentials'] as $credential)
                                <tr>
                                    <td>{{ $credential['name'] }}</td>
                                    <td><code>{{ $credential['client_id'] }}</code></td>
                                    <td class="text-muted">{{ implode(', ', $credential['redirect_uris']) }}</td>
                                    <td class="text-muted">{{ $credential['created_at'] ?: '—' }}</td>
                                </tr>
                            @endforeach
                            </x-core::table.body>
                        </x-core::table>
                    </div>
                @endif

                <form method="POST" action="{{ route('mcp-vendor-api.vendor.credentials.store') }}" id="mcp-credentials-form" class="mt-4">
                    @csrf
                    <x-core::form.text-input
                        name="name"
                        :label="'Credential name'"
                        :value="old('name', 'MCP connector')"
                        maxlength="120"
                    />

                    <x-core::form.textarea
                        name="redirect_uris"
                        :label="'Redirect URIs, one per line (max '.$payload['client']['max_redirect_uris'].')'"
                        :value="$redirectUrisValue"
                        rows="3"
                    />

                    <x-core::button type="submit" color="primary" :disabled="! $canManage">
                        {{ empty($payload['client']['credentials']) ? 'Generate credentials' : 'Rotate credentials' }}
                    </x-core::button>

                    @if (! empty($payload['client']['credentials']))
                        <p class="text-muted small mt-2 mb-0">
                            Rotating replaces your current credentials: the old client ID, secret and every app
                            connected with them stop working immediately. The new secret is shown once.
                        </p>
                    @endif
                </form>
                    </div>
                </details>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.body>
                <details>
                    <summary class="fw-semibold">If something goes wrong</summary>
                    <div class="mt-3">
                        <x-core::table class="mcp-field-table" :striped="false" :hover="false">
                            <x-core::table.body>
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
                                <td>Go to <a href="#connections">Connected apps</a> above and click <strong>Revoke</strong>. It stops working right away.</td>
                            </tr>
                            </x-core::table.body>
                        </x-core::table>

                        <x-core::alert type="warning" class="mt-3 mb-0">{{ $payload['connector']['warning'] }}</x-core::alert>
                    </div>
                </details>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3" id="advanced">
            <x-core::card.body>
                <details>
                    <summary class="fw-semibold">Advanced: manual token for programs that run on your own computer</summary>
                    <div class="mt-3">
                        <p class="text-muted">
                            Only for developers running the local <code>vendora-vendor-mcp</code> program (stdio) or a
                            command-line client. Claude, ChatGPT, Gemini and the editors above do not use this.
                        </p>

                        <pre class="bg-dark text-white p-3 rounded small">VENDORA_VENDOR_API_URL={{ $payload['setup']['env']['VENDORA_VENDOR_API_URL'] }}
VENDORA_VENDOR_API_TOKEN=&lt;token from below&gt;
VENDORA_VENDOR_MCP_SERVER={{ $payload['setup']['server'] }}</pre>

                        <h3 class="mt-4">Generate or rotate a token</h3>
                        <p class="text-muted">
                            Generating a token revokes the previous one with the same name. Tick only the permissions you need. If you tick no scopes, the token gets every permitted scope.
                        </p>
                        <form method="POST" action="{{ route('mcp-vendor-api.vendor.tokens.store') }}">
                            @csrf
                            <div class="row">
                                <div class="col-md-6">
                                    <x-core::form.text-input
                                        name="name"
                                        :label="'Token name'"
                                        :value="old('name', 'vendor-mcp')"
                                        maxlength="60"
                                    />
                                </div>
                                <div class="col-md-6">
                                    <x-core::form.text-input
                                        type="number"
                                        name="expires_in_days"
                                        :label="'Expires in days (0 = never)'"
                                        :value="old('expires_in_days', 0)"
                                        min="0"
                                        max="3650"
                                    />
                                </div>
                            </div>

                            <p class="text-muted small">
                                Use a short expiry for temporary access. 0 means the token never expires.
                            </p>

                            <div class="mb-3">
                                <span class="form-label d-block">Scopes</span>
                                <p class="text-muted small mb-2">
                                    Scopes control what the token can do. Untick all of them to grant every permitted scope, including payout access.
                                </p>
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($payload['setup']['allowed_abilities'] as $ability)
                                        <div>
                                            <x-core::form.checkbox
                                                name="abilities[]"
                                                :value="$ability"
                                                :label="$ability"
                                                no-margin
                                            />
                                            <div class="small text-muted ms-4">
                                                {{ $scopeHelp[$ability] ?? 'Scoped access for this ability.' }}
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <x-core::button type="submit" color="primary" :disabled="! $canManage">
                                Generate token
                            </x-core::button>
                        </form>

                        <h3 class="mt-4">Your tokens</h3>
                        <p class="text-muted small">
                            Scopes show what each token can do. “Never” means the token has no expiry date.
                        </p>
                        @if (empty($payload['tokens']))
                            <p class="text-muted mb-0">No MCP token yet. Generate one above.</p>
                        @else
                            <div class="table-responsive">
                                <x-core::table class="mcp-setup-table">
                                    <x-core::table.header>
                                        <th>Name</th>
                                        <th>Scopes</th>
                                        <th>Created</th>
                                        <th>Last used</th>
                                        <th>Expires</th>
                                        <th class="text-end"></th>
                                    </x-core::table.header>
                                    <x-core::table.body>
                                    @foreach ($payload['tokens'] as $token)
                                        <tr>
                                            <td>{{ $token['name'] }}</td>
                                            <td class="text-muted">{{ implode(', ', $token['abilities']) ?: '—' }}</td>
                                            <td class="text-muted">{{ $token['created_at'] ?: '—' }}</td>
                                            <td class="text-muted">{{ $token['last_used_at'] ?: 'never' }}</td>
                                            <td class="text-muted">
                                                {{ $token['never_expires'] ? 'never' : $token['expires_at'] }}
                                                @if ($token['expired']) · expired @endif
                                            </td>
                                            <td class="text-end">
                                                <form method="POST" action="{{ route('mcp-vendor-api.vendor.tokens.destroy', $token['id']) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-core::button type="submit" color="danger" size="sm">Revoke</x-core::button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </x-core::table.body>
                                </x-core::table>
                            </div>
                        @endif
                    </div>
                </details>
            </x-core::card.body>
        </x-core::card>

        <x-core::card>
            <x-core::card.body>
                <x-core::datagrid>
                    <x-core::datagrid.item>
                        <x-slot:title>Vendor</x-slot:title>
                        {{ $payload['vendor']['name'] }} &lt;{{ $payload['vendor']['email'] }}&gt;
                    </x-core::datagrid.item>
                    <x-core::datagrid.item>
                        <x-slot:title>Store</x-slot:title>
                        {{ $storeName }}
                    </x-core::datagrid.item>
                    <x-core::datagrid.item>
                        <x-slot:title>Subscription</x-slot:title>
                        {{ ucfirst(str_replace('_', ' ', $payload['subscription']['state'])) }}@if ($payload['subscription']['ends_at']) · ends {{ $payload['subscription']['ends_at'] }}@endif
                    </x-core::datagrid.item>
                </x-core::datagrid>
            </x-core::card.body>
        </x-core::card>
    </div>

    <script>
        (function () {
            // Opening a direct link such as #credentials or an in-page link must reveal
            // the matching collapsed section, while keeping manual expand/collapse.
            function openDetailsForHash() {
                var id = window.location.hash ? window.location.hash.slice(1) : '';

                if (!id) {
                    return;
                }

                var target = document.getElementById(id);

                if (!target) {
                    return;
                }

                var node = target;

                while (node && node.tagName) {
                    if (node.tagName === 'DETAILS') {
                        node.open = true;
                    }

                    node = node.parentElement;
                }
            }

            openDetailsForHash();
            window.addEventListener('DOMContentLoaded', openDetailsForHash);
            window.addEventListener('hashchange', openDetailsForHash);

            document.addEventListener('click', function (event) {
                var link = event.target.closest ? event.target.closest('a[href^="#"]') : null;

                if (!link) {
                    return;
                }

                var id = link.getAttribute('href').slice(1);

                if (!id || !document.getElementById(id)) {
                    return;
                }

                window.setTimeout(openDetailsForHash, 0);
            });
        })();

        (function () {
            var form = document.getElementById('mcp-credentials-form');

            if (!form) {
                return;
            }

            var textarea = form.querySelector('textarea[name="redirect_uris"]');

            if (!textarea) {
                return;
            }

            // The controller expects redirect_uris[] as an array. Split the textarea
            // into one hidden input per non-empty line before the form is sent.
            form.addEventListener('submit', function () {
                form.querySelectorAll('input[data-redirect-uri]').forEach(function (input) {
                    input.remove();
                });

                textarea.removeAttribute('name');

                textarea.value.split(/\r?\n/).forEach(function (line) {
                    var value = line.trim();

                    if (value === '') {
                        return;
                    }

                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'redirect_uris[]';
                    input.value = value;
                    input.setAttribute('data-redirect-uri', '');
                    form.appendChild(input);
                });
            });
        })();
    </script>
@stop
