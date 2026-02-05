# Deploy to AlwaysData

## Remote

- **Remote name:** `production`
- **URL:** `vendorabd@ssh-vendorabd.alwaysdata.net:~/vendora.git`
- Host key for `ssh-vendorabd.alwaysdata.net` is already in your `known_hosts`.

## Push from your machine

1. In a terminal in this project folder, run:
   ```bash
   git push production main
   ```
2. When prompted for **password**, use the one from your AlwaysData account (not stored in this repo).

If SSH tries too many keys and fails, use password-only auth for this host:

- **Windows (PowerShell):**
  ```powershell
  $env:GIT_SSH_COMMAND = "ssh -o IdentitiesOnly=yes -o PreferredAuthentications=password -o PubkeyAuthentication=no"
  git push production main
  ```
- Then enter your password when prompted.

## If the server says the repository does not exist

Create a bare repo and deploy hook on AlwaysData (SSH in once with the same password):

```bash
ssh vendorabd@ssh-vendorabd.alwaysdata.net
```

Then on the server:

```bash
# Create bare repo
mkdir -p ~/vendora.git
cd ~/vendora.git
git init --bare

# Optional: deploy on push (checkout to ~/www or your web root)
# See: https://github.com/alwaysdata/autodeploy-git-hook
```

After that, run `git push production main` again from your machine.

## After deploy on AlwaysData

- Point the site’s document root to the directory where the repo is checked out (e.g. `~/www` or the path used by your post-receive hook).
- Configure `.env` on the server (copy from `.env.example`, set `APP_ENV=production`, database, etc.).
- Run `composer install --no-dev` and `php artisan migrate --force` on the server if you deploy via a hook or script.
