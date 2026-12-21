# Deploy to StackCP (the live host)

Renamed from `DEPLOY_ALWAYSDATA.md` on 2026-12-04: AlwaysData was never reached, and every
value in the old file described a host that refuses us. Everything below was measured by SSH
on 2026-12-04. Nothing here is copied from an earlier document.

## Live host

| Field | Value |
|---|---|
| SSH user | `indigobangladesh.com.bd` |
| SSH host | `ssh.gb.stackcp.com` |
| Key | `~/.ssh/id_ed25519` (its pubkey comment is `800abb2537@wpcli1.lhr.stackcp.net`) — key auth only, no password |
| Home | `/home/sites/34b/8/800abb2537` |
| App root | `~/public_html/shugomall` |
| PHP | 8.3.37 (`/usr/bin/php`; `/usr/bin/php83`, `/usr/bin/php84` also exist) |
| Laravel | 13.43.0 |
| `.env` | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://shugomall.digital-papyrus.com` |
| Git checkout | **None.** There is no `.git` at the app root. Nothing pulls on the server. |

## How code actually reaches production

Not by `git push`. Plugin code arrives as copied files or tarballs, and the host holds the
evidence of that:

- `~/mcp-vendor-api-2026-11-25-r2.tar.gz` + `~/mcp-vendor-api-2026-11-25-r2.sha256`
- `~/mcp-vendor-api.prev`, `~/mcp-vendor-api.prev.20261125-095649`, `~/bk-mcp-20261129-0839`
- on the server inside the plugin: `src.bak-20261130135119/`, `routes.bak-20261130135119/`

So a deploy is: copy into `~/public_html/shugomall/platform/plugins/<plugin>`, keeping the
`.prev` / `.bak-<timestamp>` copy the host already uses, then clear caches. As of 2026-12-04
`bootstrap/cache/` holds only `packages.php` and `services.php`, so there is no route or config
cache to rebuild — but `php artisan optimize:clear` is the safe step after any copy.

## AlwaysData is not this project's host

- `git remote production` still points at `vendorabd@ssh-vendorabd.alwaysdata.net:~/vendora.git`.
- That host answers, but rejects every key on this machine:
  `Permission denied (publickey,password,keyboard-interactive)`.
- No password for it is stored in this repo, and `cmdkey /list` holds no AlwaysData credential.
- `git push production main` therefore cannot deploy. AGENTS.md H10 forbids it in any case.
- The remote is left in place; treat it as dead until Zia says otherwise.

## Verification commands (read-only, safe on production)

```bash
ssh -i ~/.ssh/id_ed25519 indigobangladesh.com.bd@ssh.gb.stackcp.com \
  'cd ~/public_html/shugomall && php artisan --version && php -v | head -1'
```

Route inventory (write the dump into `$HOME`, never `/tmp` — `/tmp` is per SSH session on this
host and the file disappears when the session ends):

```bash
ssh -i ~/.ssh/id_ed25519 indigobangladesh.com.bd@ssh.gb.stackcp.com \
  'cd ~/public_html/shugomall && php artisan route:list --json > ~/prod-routes.json && wc -c ~/prod-routes.json'
```

Last measured 2026-12-04: **1562 routes** (`sha256 ce0ec6db28227eb9d…`). `scp` is disabled on
this host (`Connection closed`); stream files with `ssh … 'cat <path>' > local`.

## What a deploy must not do

- AGENTS.md **H7** stands: no agent writes to the production server or database without a brief
  carrying `ZIA-APPROVED: <release id> <environment> <date>`. The commands above are read-only.
- Do not run `migrate`, `migrate:fresh`, `db:wipe`, or any seeder against this host.
