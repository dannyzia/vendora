@extends('plugins/marketplace::themes.vendor-dashboard.layouts.master')

@push('header')
    <style>
        /* The connector URL is printed inside a <pre>; wrap it so a long URL cannot
           push the dashboard sideways. */
        .mcp-setup code,
        .mcp-setup pre {
            white-space: pre-wrap;
            word-break: break-word;
        }

        .mcp-setup pre {
            margin-bottom: 0;
        }
    </style>
@endpush

@section('content')
    <div class="mcp-setup">
        <x-core::card class="mb-3">
            <x-core::card.body>
                <p class="text-muted">
                    What an AI assistant can do with your store, the access you approve, and how to connect it safely.
                    Everything here applies to {{ parse_url($guide['issuer'], PHP_URL_HOST) ?: 'this marketplace' }} only.
                </p>
                <x-core::button
                    tag="a"
                    color="primary"
                    icon="ti ti-arrow-left"
                    :href="$guide['setup_url']"
                >
                    Back to MCP setup
                </x-core::button>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.header>
                <x-core::card.title>Why connect your store</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <ul class="mb-0">
                    <li><strong>Your store, nobody else's.</strong> The connection is bound to your vendor account and store. No tool accepts a store id, vendor id or customer id, so an assistant can never reach another seller's data.</li>
                    <li><strong>Read first, write only if you tick it.</strong> Every approval includes <code>{{ $guide['default_scope'] }}</code>. Changing products, stock or shipments needs one of the optional scopes, and you choose them on the approval screen.</li>
                    <li><strong>No password sharing.</strong> Your assistant signs in through this marketplace and receives its own short-lived access token ({{ $guide['access_token_minutes'] }} minutes) that refreshes silently for up to {{ $guide['refresh_token_days'] }} days.</li>
                    <li><strong>Per-app revocation.</strong> Each app you approve appears under <em>Connected apps</em>. Revoking one kills its refresh and access tokens immediately and leaves your other apps connected.</li>
                    <li><strong>You decide what it may change.</strong> Store profile edits, products, stock, shipments and withdrawal requests are all opt-in on the approval screen. Leave them unticked and the app is read-only; tick them and it can act, until you revoke it.</li>
                    <li><strong>Cut everything at once.</strong> Rotating your connector credentials retires the old client id and secret and revokes every grant they held.</li>
                </ul>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.header>
                <x-core::card.title>What you approve</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <p class="text-muted">
                    Scopes are the only thing that decides what an assistant may call. Approval always includes read
                    access; the rest is your choice, per app.
                </p>

                <x-core::table>
                    <x-core::table.header>
                        <th>Scope</th>
                        <th>When</th>
                        <th>What it allows</th>
                    </x-core::table.header>
                    <x-core::table.body>
                    <tr>
                        <td><code>{{ $guide['default_scope'] }}</code></td>
                        <td><span class="badge bg-success-lt">Always</span></td>
                        <td>Store profile, subscription, product list and details, order list and details, and the store summary.</td>
                    </tr>
                    @foreach ($guide['optional_scopes'] as $scope)
                        <tr>
                            <td><code>{{ $scope['ability'] }}</code></td>
                            <td><span class="badge bg-blue-lt">Opt-in</span></td>
                            <td>
                                {{ $scope['label'] }}
                                @if ($scope['ability'] === 'vendor:products')
                                    — create, update and delete products, prices and variations.
                                @elseif ($scope['ability'] === 'vendor:inventory')
                                    — stock quantity, stock status and storehouse management.
                                @elseif ($scope['ability'] === 'vendor:orders')
                                    — shipment status, tracking number, carrier, tracking link and dates.
                                @elseif ($scope['ability'] === 'vendor:write')
                                    — store profile fields, products, stock, shipments and withdrawal requests.
                                @elseif ($scope['ability'] === 'vendor:payouts')
                                    — revenue and withdrawal reads, and withdrawal requests.
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </x-core::table.body>
                </x-core::table>

                @if (! empty($guide['blocked_abilities']))
                    <x-core::alert type="warning" class="mt-3">
                        Never granted through an AI assistant:
                        @foreach ($guide['blocked_abilities'] as $ability)
                            <code>{{ $ability }}</code>@if (! $loop->last), @endif
                        @endforeach
                        — they are only available on the manual token described at the end of this page.
                    </x-core::alert>
                @endif

                <p class="text-muted mb-0">
                    You can review and revoke each app under <em>Connected apps</em> on the setup page at any time.
                </p>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.header>
                <x-core::card.title>Connect an AI assistant</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <p>Your connector URL is:</p>
                <div class="mb-3">
                    <x-core::form.text-input
                        name="connector_url"
                        :value="$guide['connector_url']"
                        readonly
                        :input-group="true"
                        wrapper-class="mb-0"
                    >
                        <x-slot:append>
                            <x-core::copy :copyable-state="$guide['connector_url']" class="input-group-text" />
                        </x-slot:append>
                    </x-core::form.text-input>
                </div>

                <h3>Remote connector (Claude, ChatGPT and similar)</h3>
                <ol>
                    <li>Open the assistant's connector settings and choose to add a custom connector.</li>
                    <li>Paste the connector URL above. Use <code>https://</code> exactly as shown — no trailing path, no query string.</li>
                    <li>The assistant opens this marketplace's sign-in. Sign in as your vendor account.</li>
                    <li>On the approval screen, check the extra access you want (for example stock updates), then allow it.</li>
                    <li>The app appears under <em>Connected apps</em> and can start reading your store.</li>
                </ol>

                <x-core::alert type="warning">
                    Your assistant may show a standard warning for a custom or unpublished connector. That is expected:
                    this connector is hosted by this marketplace, not by the assistant vendor.
                </x-core::alert>

                <x-core::tab class="mt-3">
                    <x-core::tab.item id="guide-claude" label="Claude" :is-active="true" />
                    <x-core::tab.item id="guide-chatgpt" label="ChatGPT" />
                    <x-core::tab.item id="guide-gemini" label="Gemini" />
                </x-core::tab>

                <x-core::tab.content class="pt-3">
                    <x-core::tab.pane id="guide-claude" :is-active="true">
                        <p class="text-muted mb-0">
                            Add the connector URL as a custom connector. No Client ID or secret is needed; Claude
                            registers itself and uses the sign-in flow above.
                        </p>
                    </x-core::tab.pane>
                    <x-core::tab.pane id="guide-chatgpt">
                        <p class="text-muted mb-0">
                            Add the connector URL as a custom connector in developer-mode settings. ChatGPT registers
                            itself and asks you to approve access the same way.
                        </p>
                    </x-core::tab.pane>
                    <x-core::tab.pane id="guide-gemini">
                        <p class="text-muted mb-0">
                            If the connector UI asks for a Client ID, Client secret and redirect URI instead of a bare
                            URL, generate <em>Connector credentials</em> on the setup page and register a redirect URI
                            the setup page lists. A secret is shown once.
                        </p>
                    </x-core::tab.pane>
                </x-core::tab.content>

                @if (! empty($guide['suggested_redirect_uris']))
                    <h3 class="mt-4">Redirect URIs this server accepts</h3>
                    <p class="text-muted">
                        Register the one your connector shows you, exactly as shown, including any path. At most
                        {{ $guide['max_redirect_uris'] }} per credential. Loopback URIs such as
                        <code>http://127.0.0.1:PORT/callback</code> are also accepted for local clients.
                    </p>
                    <ul class="mb-0">
                        @foreach ($guide['suggested_redirect_uris'] as $uri)
                            <li><code>{{ $uri }}</code></li>
                        @endforeach
                    </ul>
                @endif
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.header>
                <x-core::card.title>What you can ask an assistant</x-core::card.title>
            </x-core::card.header>
            <x-core::card.body>
                <p class="text-muted">
                    Each row lists the tool the assistant calls and the scope it needs. With only
                    <code>{{ $guide['default_scope'] }}</code>, the read rows work and every write row asks you to
                    reconnect with the matching scope.
                </p>

                <div class="table-responsive">
                    <x-core::table>
                        <x-core::table.header>
                            <th>Ask</th>
                            <th>Tool</th>
                            <th>Scope</th>
                        </x-core::table.header>
                        <x-core::table.body>
                        <tr>
                            <td>"Summarise the last 30 days: orders, revenue and low stock."</td>
                            <td><code>vendor_get_summary</code></td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Which of my products are out of stock?"</td>
                            <td><code>vendor_list_products</code> with <code>stock_status=out_of_stock</code></td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Export my catalogue so I can edit it."</td>
                            <td><code>vendor_export_products</code></td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Load these 40 products I prepared, and show me the change first."</td>
                            <td><code>vendor_import_products</code>, dry run until you approve it</td>
                            <td><span class="badge bg-blue-lt">vendor:products</span></td>
                        </tr>
                        <tr>
                            <td>"What did I pay for my subscription, and when?"</td>
                            <td><code>vendor_list_subscription_invoices</code></td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Show the variations and price of product 128."</td>
                            <td><code>vendor_get_product</code> with <code>id=128</code></td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Show orders placed between 2026-11-01 and 2026-11-07."</td>
                            <td><code>vendor_list_orders</code> with a date range</td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Where is order 4521 and who do I ship it to?"</td>
                            <td><code>vendor_get_order</code> with <code>id=4521</code></td>
                            <td><span class="badge bg-success-lt">{{ $guide['default_scope'] }}</span></td>
                        </tr>
                        <tr>
                            <td>"Create a draft product called 'Cotton Panjabi' at 1450 BDT."</td>
                            <td><code>vendor_create_product</code> with <code>status=draft</code></td>
                            <td><span class="badge bg-blue-lt">vendor:products</span></td>
                        </tr>
                        <tr>
                            <td>"Put product 128 on sale at 1190 BDT until 30 November."</td>
                            <td><code>vendor_update_pricing</code></td>
                            <td><span class="badge bg-blue-lt">vendor:products</span></td>
                        </tr>
                        <tr>
                            <td>"Set product 128 to 40 units in stock."</td>
                            <td><code>vendor_update_inventory</code> with <code>quantity=40</code></td>
                            <td><span class="badge bg-blue-lt">vendor:inventory</span></td>
                        </tr>
                        <tr>
                            <td>"Mark order 4521 as delivered, tracking ABC123 with Pathao."</td>
                            <td><code>vendor_update_shipment</code></td>
                            <td><span class="badge bg-blue-lt">vendor:orders</span></td>
                        </tr>
                        <tr>
                            <td>"What did I earn last month, and where is my withdrawal?"</td>
                            <td><code>vendor_list_revenues</code>, <code>vendor_list_withdrawals</code></td>
                            <td><span class="badge bg-danger-lt">Not available via OAuth</span></td>
                        </tr>
                        <tr>
                            <td>"Buy the Basic plan and renew it automatically."</td>
                            <td><code>vendor_subscribe_to_plan</code>, <code>vendor_set_subscription_auto_renew</code></td>
                            <td><span class="badge bg-warning-lt">vendor:write</span></td>
                        </tr>
                        <tr>
                            <td>"Send me the invoice, the shipping label and the payment slip of order 4521."</td>
                            <td><code>vendor_get_order_document</code> with <code>document=invoice</code>, <code>shipping_label</code> or <code>payment_proof</code></td>
                            <td><span class="badge bg-blue-lt">vendor:orders</span></td>
                        </tr>
                        <tr>
                            <td>"Create every version of this panjabi from these sizes, then set the price of each."</td>
                            <td><code>vendor_generate_product_versions</code>, <code>vendor_update_product_versions</code></td>
                            <td><span class="badge bg-blue-lt">vendor:products</span></td>
                        </tr>
                        <tr>
                            <td>"Upload this product photo, then set my dashboard to Bangla."</td>
                            <td><code>vendor_upload_media</code>, <code>vendor_update_language_settings</code></td>
                            <td><span class="badge bg-warning-lt">vendor:write</span></td>
                        </tr>
                        </x-core::table.body>
                    </x-core::table>
                </div>

                <p class="text-muted mt-3 mb-0">
                    A bulk import writes each row on its own: one response can contain created, updated and failed rows
                    together, so read <code>summary</code> and the per-row <code>data</code>. When every row fails, the
                    call answers 422 instead of reporting success. A row holding an empty <code>price</code>,
                    <code>quantity</code>, <code>sale_type</code>, <code>status</code> or <code>stock_status</code> is
                    rejected rather than blanking the stored value, and a dry run warns when a sale would be cleared.
                </p>

                <p class="text-muted mt-3 mb-0">
                    Deleting a product or a variation always needs an explicit confirmation from you; an assistant
                    cannot set it on its own. Revenue, withdrawal and store-profile actions need the manual token
                    described below.
                </p>

                <p class="text-muted mt-3 mb-0">
                    Documents travel as base64, because a connector cannot receive a file: the invoice, the shipping
                    label and the customer payment slip come back with <code>file_name</code>, <code>mime_type</code>
                    and <code>size</code>, and a document above 8 MB is refused rather than truncated. A subscription
                    purchase, and a cancellation, each need an explicit confirmation flag, and an image upload is
                    checked server-side for type and size before it is stored.
                </p>
            </x-core::card.body>
        </x-core::card>

        <x-core::card class="mb-3">
            <x-core::card.body>
                <details>
                    <summary class="fw-semibold">Advanced / Local: the manual token and the local MCP server</summary>
                    <div class="mt-3">
                        <x-core::alert type="info">
                            This section is not part of normal vendor setup. Use it only for the local
                            <code>vendora-vendor-mcp</code> server or a command-line client that cannot use the browser
                            sign-in above.
                        </x-core::alert>

                        <h3>Local server environment</h3>
                        <pre class="bg-dark text-white p-3 rounded small">VENDORA_VENDOR_API_URL={{ $guide['connector_url'] }}
VENDORA_VENDOR_API_TOKEN=&lt;token from the setup page&gt;
VENDORA_VENDOR_MCP_SERVER=vendora-vendor-mcp</pre>
                        <p class="text-muted mt-2">
                            The local server listens on loopback and forwards each tool call to this marketplace with
                            your token. A local callback on <code>http://127.0.0.1</code> is accepted by the connector
                            flow too, which is what a native client that listens on an ephemeral port uses.
                        </p>

                        <h3>What a manual token can do</h3>
                        <p class="text-muted">
                            A manual token is granted the abilities you tick when you generate it, including
                            <code>vendor:write</code> (store profile edits) and <code>vendor:payouts</code> (revenue and
                            withdrawal reads, withdrawal requests). Generate the narrowest token that does the job, and
                            revoke it from the setup page when you are done.
                        </p>
                        <p class="text-muted">
                            Wildcard tokens are rejected by the API, and an ability you did not grant simply hides the
                            matching tools from the assistant.
                        </p>

                        <x-core::button tag="a" color="primary" :href="$guide['setup_url']">
                            Generate or revoke a token on the MCP setup page
                        </x-core::button>
                    </div>
                </details>
            </x-core::card.body>
        </x-core::card>

        <p class="text-muted">
            Scopes, redirect URIs and token lifetimes on this page are read from this marketplace's live OAuth settings.
        </p>
    </div>
@stop
