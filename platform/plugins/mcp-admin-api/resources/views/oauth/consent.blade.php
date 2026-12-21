<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authorize {{ $client['name'] ?: 'an MCP client' }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; background: #f4f6f9; color: #1f2937;
            font: 15px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; }
        .wrap { max-width: 620px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 24px; }
        h1 { margin: 0 0 6px; font-size: 21px; }
        h2 { margin: 22px 0 10px; font-size: 13px; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; }
        p { margin: 0 0 12px; }
        .muted { color: #6b7280; font-size: 13px; }
        code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12.5px; }
        .target { display: block; margin-top: 6px; padding: 10px 12px; background: #f9fafb;
            border: 1px solid #e5e7eb; border-radius: 8px; word-break: break-all; }
        .scope { display: flex; gap: 9px; align-items: flex-start; padding: 7px 0; }
        .scope input { margin-top: 3px; }
        .fixed { padding: 9px 12px; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; font-size: 14px; }
        .warn { margin-top: 14px; padding: 10px 12px; background: #fef2f2; border: 1px solid #fecaca;
            border-radius: 8px; color: #991b1b; font-size: 13.5px; }
        .row { display: flex; gap: 10px; margin-top: 22px; flex-wrap: wrap; }
        button { border: 0; border-radius: 8px; padding: 11px 18px; font: inherit; cursor: pointer; }
        .primary { background: #2563eb; color: #fff; }
        .ghost { background: #f3f4f6; color: #374151; }
        dl { display: grid; grid-template-columns: 118px 1fr; gap: 5px 12px; margin: 0; font-size: 14px; }
        dt { color: #6b7280; }
        dd { margin: 0; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <h1>Authorize {{ $client['name'] ?: 'an MCP client' }}</h1>
        <p class="muted">This app wants to control the marketplace through the Vendora Admin MCP server.</p>

        <h2>Requesting app</h2>
        <dl>
            <dt>App</dt>
            <dd>{{ $client['name'] ?: 'Unnamed MCP client' }}</dd>
            <dt>Client ID</dt>
            <dd><code>{{ $client['client_id'] }}</code></dd>
            <dt>Signed in as</dt>
            <dd>{{ $admin['name'] }} &lt;{{ $admin['email'] }}&gt;</dd>
            <dt>Redirects to</dt>
            <dd><strong>{{ $redirect_host }}</strong><code class="target">{{ $redirect_uri }}</code></dd>
        </dl>

        <h2>Access</h2>
        <p class="fixed">Read the marketplace: products, orders, customers, stores, reports <span class="muted">— always included</span></p>
        <p class="muted" style="margin-top:12px">Everything below is off unless you tick it. Whatever you tick applies immediately to any app using this connection. You can revoke it later from the admin panel.</p>

        <form method="POST" action="{{ $action }}">
            @csrf
            <input type="hidden" name="client_id" value="{{ $client['client_id'] }}">
            <input type="hidden" name="redirect_uri" value="{{ $redirect_uri }}">
            <input type="hidden" name="response_type" value="code">
            <input type="hidden" name="scope" value="{{ implode(' ', $requested_scopes) }}">
            <input type="hidden" name="state" value="{{ $state }}">
            <input type="hidden" name="code_challenge" value="{{ $code_challenge }}">
            <input type="hidden" name="code_challenge_method" value="S256">
            @if ($resource)
                <input type="hidden" name="resource" value="{{ $resource }}">
            @endif

            @foreach ($optional_scopes as $scope)
                <label class="scope">
                    <input type="checkbox" name="scopes[]" value="{{ $scope['ability'] }}">
                    <span>{{ $scope['label'] }} <span class="muted">({{ $scope['ability'] }})</span></span>
                </label>
            @endforeach

            <div class="warn">
                An authorised app acts with your admin permissions. Only connect clients you control.
            </div>

            <div class="row">
                <button class="primary" type="submit" name="decision" value="approve">Allow access</button>
                <button class="ghost" type="submit" name="decision" value="deny">Cancel</button>
            </div>
        </form>
    </div>
</div>
</body>
</html>
