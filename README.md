# Mail Server

Self-hosted mail server with a web admin panel and webmail.

- **Postfix** (SMTP), **Dovecot** (IMAP, LMTP, SASL) and **Rspamd** (antispam, DKIM signing) run in Docker.
- **PostgreSQL** holds domains, mailboxes, aliases, password hashes and quotas, and the panel's own users, invitations and API keys. Postfix and Dovecot read it directly.
- **Admin panel** (Laravel 13, Vue 3, Inertia) runs on the host next to nginx and php-fpm. It manages the data above and includes webmail, drafts, scheduled sending and a dashboard with message counts.

## Features

- Domains, mailboxes and aliases (including catch-all) with per-mailbox quota.
- Automatic DKIM key generation per domain, optional DNS sync through Cloudflare (several Cloudflare accounts, keys kept by administrators on the API keys page).
- Webmail: threads, search, folders, drag and drop, Cc/Bcc, rich text, attachments, inline images, drafts with autosave, an "All mail" view (every folder and the scheduled queue, except Junk and Trash) and scheduled sending.
- Admin shortcut that opens any mailbox's webmail without its password (Dovecot master user).
- Dashboard with live message counts per mailbox and an unread notification, growth charts, setup health, scheduled sending stats and a domain report.
- Sign-in with a password or with Google, optional two-factor authentication (authenticator app and recovery codes), e-mail verification and password reset.
- The first user to register becomes the administrator (every domain and mailbox, user management). Other users join by invitation and get whole domains or single mailboxes. An administrator can make other users administrators.
- A settings page for every user: name, password and two-factor authentication.
- Install and update scripts for Debian and Ubuntu (`install.sh` with a guided dialog, `update.sh`).
- Responsive layout for phones.

## Architecture

```mermaid
flowchart LR
    subgraph internet["Internet"]
        sender(["Other mail servers"])
        client(["Mail clients"])
        browser(["Admin in a browser"])
        cf(["Cloudflare API"])
    end

    subgraph host["Host"]
        nginx["nginx + php-fpm<br/><b>Admin panel</b><br/>Laravel + Vue, webmail"]
        cron["cron<br/>schedule:run, every minute"]
        certbot[("/etc/letsencrypt<br/>TLS certificate")]
        dkim[("docker/data/dkim<br/>DKIM private keys")]
    end

    subgraph docker["Docker compose"]
        postfix["<b>Postfix</b><br/>SMTP"]
        rspamd["<b>Rspamd</b><br/>spam checks, DKIM signing"]
        redis[("Redis")]
        dovecot["<b>Dovecot</b><br/>IMAP, LMTP, SASL"]
        pg[("<b>PostgreSQL</b><br/>domains, mailboxes,<br/>aliases, scheduled mail")]
        vmail[("vmail volume<br/>Maildir")]
    end

    sender -- "25" --> postfix
    client -- "587 / 465 submit" --> postfix
    client -- "143 / 993 read" --> dovecot
    browser -- "443" --> nginx

    postfix -- "milter 11332" --> rspamd
    rspamd --- redis
    postfix -- "LMTP 24" --> dovecot
    postfix -. "SASL 12345" .-> dovecot
    dovecot --- vmail

    postfix -- "SQL lookups" --> pg
    dovecot -- "SQL auth + quota" --> pg
    nginx -- "read / write" --> pg

    nginx -- "webmail: IMAP 993" --> dovecot
    nginx -- "webmail: SMTP 465" --> postfix
    nginx -- "writes keys" --> dkim
    dkim -- "read-only" --> rspamd
    cron --> nginx
    nginx -. "optional DNS sync" .-> cf

    certbot -. "read-only" .-> postfix
    certbot -. "read-only" .-> dovecot
```

| Part | Role |
|---|---|
| **Postfix** | Accepts mail on 25, takes authenticated submission on 587 and 465, looks up domains, mailboxes and aliases in Postgres, passes every message through Rspamd and delivers accepted mail to Dovecot over LMTP. |
| **Rspamd** | Antispam milter. Signs outgoing mail with the per-domain DKIM keys. Uses Redis for its state. |
| **Dovecot** | IMAP on 143 and 993, LMTP delivery into Maildir, SASL login for Postfix and per-mailbox quota from Postgres. |
| **PostgreSQL** | Single source of truth for all mail routing data and the panel's own tables. Published on loopback only. |
| **Admin panel** | Laravel and Vue (Inertia) on the host. Manages everything above, plus webmail, drafts, scheduled sending and the dashboard. The only component that writes to Postgres. |
| **certbot** | Runs on the host and issues the one certificate that Postfix and Dovecot mount read-only. |

The admin panel runs outside Docker and reaches Postgres on `127.0.0.1:5432` and Dovecot and Postfix on their published ports. TLS certificates come from the host's own certbot, and both containers mount `/etc/letsencrypt` read-only.

## Requirements

- A server with a public IP, a mail hostname with a valid DNS record and ports 25, 465, 587, 143 and 993 open
- Docker with the compose plugin
- PHP 8.4 or newer with `pdo_pgsql`, `mbstring`, `openssl`, `iconv`, plus Composer
- A recent Node.js LTS (only to build the frontend)
- nginx (or another web server) with php-fpm and certbot on the host

## Quick install (Debian or Ubuntu)

On a fresh server with a public IP and a DNS A record for the mail host name, clone the repository somewhere the web server can read (not `/root` or `/home`) and run the installer:

```bash
git clone <repository url> /opt/mailserver
cd /opt/mailserver
sudo ./install.sh --host mail.example.com --domain example.com --email you@example.com
```

It installs Docker, PHP 8.4, Composer, Node.js, nginx and certbot, creates both `.env` files with random secrets, gets the certificate, starts the mail stack, builds the panel and adds the cron entry. Without options it opens a guided dialog (whiptail, preinstalled on Debian and Ubuntu): a welcome screen, the host name, mail domain, Let's Encrypt e-mail, time zone and the sender of the system e-mail (default `noreply@your-domain`, a bare name such as `no-reply` gets the mail domain, `--from` sets it without the dialog, earlier values are pre-filled when you run it again), a summary with warnings (for example when the DNS record does not point at this server) and then five steps with a short progress line each. The details of every command go to `/var/log/mailserver-install.log`, and a failure shows the last lines of it. A final screen lists the next steps. With all options and `-y`, or in a script or CI, there is no dialog and no question (`--no-tui` gives plain command-line questions). It can be run again: existing `.env` files and secrets are kept. At the end it prints the next steps (create the administrator, firewall, DNS records).

### Updating

```bash
cd /opt/mailserver
sudo ./update.sh
```

`update.sh` needs no questions. It pulls the new code (`git pull --ff-only`, it stops if tracked files have local changes), backs up the database to `/var/backups/mailserver` (the last 10 are kept), rebuilds the mail containers, puts the panel in maintenance mode, runs `composer install`, the migrations and the frontend build, reloads php-fpm and switches the panel back on. If a step fails the panel is switched back on and the path of the backup is printed together with the restore command. The panel runs on the host, so it is updated here as well and not inside a container.

Options: `--no-git` (use the code as it is), `--no-backup`, `--pull` (also pull newer images of Postgres, Redis and Rspamd, off by default so the database version is not upgraded on its own) and `--force` (rebuild even without new commits). It does not change the `.env` files, the nginx site or the certificate, use `./install.sh` again for those.

The installer uses the official installers of Docker (get.docker.com), Node.js (NodeSource) and Composer, and the PHP packages of ondrej/sury. If you prefer to control that, follow the manual steps below.

## First run (manual)

### 1. Mail stack

```bash
cp .env.example .env
# Set APP_DOMAIN, MAIL_DOMAIN, DB_PASSWORD and DOVECOT_MASTER_PASSWORD.
# Generate secrets with: openssl rand -base64 32 | tr -d '/+=' | cut -c1-32

# Get a certificate for APP_DOMAIN first (Postfix and Dovecot wait for it):
sudo certbot certonly --nginx -d mail.example.com

docker compose up -d --build
```

Postfix and Dovecot refuse to start while `DB_PASSWORD` or `DOVECOT_MASTER_PASSWORD` is empty or `change-me`.

### 2. Admin panel

```bash
cd admin
cp .env.example .env
# Set APP_URL, APP_DOMAIN, APP_ENV=production, APP_DEBUG=false, APP_TIMEZONE,
# the same DB_* and DOVECOT_MASTER_PASSWORD as the root .env,
# MAIL_MAILER=postfix and MAIL_FROM_ADDRESS (a mailbox you create in the panel),
# and the GOOGLE_* values if you want Google sign-in.
# Set SESSION_SECURE_COOKIE=true when served over HTTPS.

composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
npm ci && npm run build
```

Point nginx at `admin/public` with php-fpm and open the site. With no users yet it offers to create the administrator (see "Sign-in, two-factor authentication and users" below). Google sign-in is optional.

### 3. Cron for scheduled mail

Scheduled messages are stored in the database and sent by Laravel's scheduler. Add this entry for the user that runs the panel:

```cron
* * * * * cd /path/to/admin && php artisan schedule:run >> /dev/null 2>&1
```

Without it, messages queued with "Send later" are never sent. A message is retried up to 3 times and then marked as failed.

### Adding mail

1. **Domains**: add `example.com`. A 2048-bit DKIM key is generated, the private key is written to `docker/data/dkim` (read by rspamd) and the public key is shown under "DNS".
2. **Mailboxes**: add `user@example.com` and a password. Postfix and Dovecot pick it up immediately.
3. **Aliases**: `info@example.com` to `user@example.com`, or `@example.com` as a catch-all.
4. **Webmail**: press **Open** on a mailbox in the Mailboxes list (or on the dashboard). The panel signs in as that mailbox with the Dovecot master user, so no mailbox password is needed. There is no separate webmail login or mailbox picker page.

## Environment variables

Two files, because two things read them. The root `.env` is for `docker-compose.yml` (Postgres, Postfix, Dovecot). `admin/.env` is for the Laravel panel on the host. Values marked "same" must be identical in both files.

### Root `.env`

| Variable | What it does |
|---|---|
| `APP_DOMAIN` | **The server's hostname**, for example `mail.example.com`. It is the MX target, the Postfix and Dovecot hostname and banner, the TLS certificate name (`/etc/letsencrypt/live/<APP_DOMAIN>/`) and where mail clients connect. Needs a public A/AAAA record and a matching PTR. Same in `admin/.env`. |
| `MAIL_DOMAIN` | **A domain name for Postfix's own local mail**, for example `example.com` (Postfix `mydomain` and `myorigin`). It is only the sender domain of system messages such as bounces from the container. It does **not** define which domains you host, those are added in the panel under Domains. Use your main domain. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Creates the Postgres database and user, and is what Postfix and Dovecot use for their SQL lookups. Same in `admin/.env`. |
| `APP_TIMEZONE` | Time zone of the mail containers (Postfix, Dovecot, Rspamd), so log times and the `Date` header of outgoing mail use it. Default `UTC`. Use the same value as in `admin/.env`. |
| `DOVECOT_MASTER_PASSWORD` | Password of the Dovecot master user. Lets the panel open any mailbox in webmail and send scheduled mail without mailbox passwords. Same in `admin/.env`. |

### `admin/.env`

Only variables that differ from the framework defaults are in `admin/.env.example`.

| Variable | What it does |
|---|---|
| `APP_NAME` | Application name. |
| `APP_ENV` | `local` or `production`. |
| `APP_KEY` | Encrypts sessions and the webmail credentials kept in the session. Create it with `php artisan key:generate`. Back it up. Changing it later logs everyone out and makes the two-factor secrets and the saved Cloudflare tokens unreadable. |
| `APP_DEBUG` | Detailed error pages. Must be `false` in production. |
| `APP_URL` | Public URL of the panel. The Google redirect URI is built from it as `APP_URL/auth/google/callback`. |
| `APP_TIMEZONE` | Time zone for dates in the UI. Default `UTC`. |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT` | `pgsql`, `127.0.0.1`, `5432`. Postgres is published on loopback. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Same as the root `.env`. |
| `APP_DOMAIN` | Same as the root `.env`. Used as the MX target when syncing DNS. |
| `DOVECOT_MASTER_PASSWORD` | Same as the root `.env`. |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Optional. Google OAuth client, enables "Sign in with Google". Without it people sign in with e-mail and password. |
| `MAIL_MAILER`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | System e-mail (invitations, verification, password reset) goes through this stack's own Postfix. Use `MAIL_MAILER=postfix` and a `MAIL_FROM_ADDRESS` that is an existing mailbox, for example `noreply@example.com`. `install.sh` writes it (default `noreply@your-domain`), the mailbox itself is created by an administrator in the panel. The panel signs in as that mailbox with the Dovecot master user, no mailbox password is stored. |
| `SESSION_SECURE_COOKIE` | `true` when the panel is served over HTTPS. With `false` on HTTPS or `true` on plain HTTP the login loops. |

### Optional overrides

These work without being set. Add them to `admin/.env` only to change the default.

| Variable | Default | What it does |
|---|---|---|
| `DKIM_KEYS_PATH` | `../docker/data/dkim` | Where DKIM private keys are written. Must be the host path mounted into rspamd. |
| `MAIL_DEFAULT_QUOTA_MB` | `3072` | Quota suggested for new mailboxes. |
| `IMAP_HOST`, `SMTP_HOST` | `127.0.0.1` | Where webmail connects (IMAP 993, SMTP 465). `SMTP_HOST` is also used for the system e-mail. |
| `DOVECOT_MASTER_USER` | `admin` | Must match `docker/dovecot/master-users.template`. |
| `SESSION_LIFETIME` | `120` | Minutes until an idle session expires. |
| `LOG_LEVEL` | `debug` | Use `error` in production. Logs go to `storage/logs/laravel.log`. |
| `INERTIA_SSR_ENABLED` | `false` | There is no SSR bundle. |

Everything else (sessions, cache and queue in the database, locale) uses Laravel's defaults.

## Sign-in, two-factor authentication and users

**First administrator.** On a fresh install there are no users, so opening the panel shows **Create the administrator**: name, e-mail and password, or **Continue with Google**. That first user becomes the administrator and registration closes for good, after that people join only by invitation. Whoever opens the panel first gets full control, so register right after the first start, before the panel is reachable by others. The first administrator's e-mail counts as verified without a link, because no mail can be sent yet.

**Making other administrators.** On **Users** an administrator presses the shield icon next to a user and types the user's address to confirm. You cannot change your own role, so there is always at least one administrator. An administrator sees and changes every domain, mailbox and alias, opens any mailbox in webmail, and invites, deletes and promotes users, so give the role only to people you fully trust.

**Google sign-in (optional).**

1. In the [Google Cloud console](https://console.cloud.google.com/apis/credentials) create an **OAuth client ID** of type **Web application**.
2. Add this **Authorized redirect URI**. It is always your `APP_URL` plus `/auth/google/callback`, scheme included, for example:
   `https://<your panel host>/auth/google/callback` (locally `http://127.0.0.1:8000/auth/google/callback`)
3. Put the values in `admin/.env`:

   ```env
   APP_URL=https://<your panel host>
   GOOGLE_CLIENT_ID=...
   GOOGLE_CLIENT_SECRET=...
   MAIL_MAILER=postfix
   MAIL_FROM_ADDRESS=noreply@example.com
   ```
4. Create the mailbox from `MAIL_FROM_ADDRESS` in the panel, run `php artisan config:clear` and open the panel.

**Two-factor authentication is optional.** A user turns it on in the account menu (**Two-factor authentication**), scans a QR code with an authenticator app and gets 8 recovery codes, each works once. After that a code is asked once per session, for a password sign-in and for Google alike. Turning it off needs a current or a recovery code. An administrator can reset the second factor of a user on the **Users** page.

**Users join by invitation, and only administrators invite.** On **Users** an administrator enters an e-mail and picks what the user gets:

| Access | What the user can do |
|---|---|
| Domain | Everything on that domain: the domain itself (enable, disable, delete, DNS), its mailboxes and aliases. Adding a new domain stays with administrators. |
| Single mailbox | See the mailbox, open it in webmail, change its name and password. Quota, enabling and deleting need the domain. |

The invited user gets a link valid for 7 days, sets a name and a password, then signs in. The link also confirms the e-mail address. An invited address can sign in with Google instead, if it is the same address. Domain and mailbox access can be changed later, and **Resend** issues a new link.

**Settings.** Every user has a **Settings** page in the account menu: change the name, change the password (the current one is asked, a user who only signed in with Google sets a first password without it) and turn two-factor authentication on or off. Changing the e-mail address is not possible.

**Locked out.** If a user with two-factor authentication loses the phone and the recovery codes, an administrator resets it on the Users page. If that is the only administrator, reset it from a console:

```bash
php artisan tinker --execute="App\\Models\\User::where('email', 'you@example.com')->update(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);"
```

To make a user an administrator from the console, for example when the last administrator lost access:

```bash
php artisan tinker --execute="App\\Models\\User::where('email', 'you@example.com')->update(['is_admin' => true]);"
```

Every administrator controls the panel, so protect their passwords, Google accounts and mailboxes.

## Connect a mail client

After adding a domain and a mailbox you can use any mail client (Thunderbird, Apple Mail, Outlook, a phone). The server name is always `APP_DOMAIN`, not the domain of the address.

| | Setting |
|---|---|
| **Username** | The full address, `user@example.com` |
| **Password** | The mailbox password from the panel |
| **Incoming (IMAP)** | `mail.example.com`, port **993**, SSL/TLS |
| **Outgoing (SMTP)** | `mail.example.com`, port **465**, SSL/TLS (or **587** with STARTTLS) |
| **Authentication** | Normal password. Plain logins are only accepted over TLS. |

Port 143 exists but plaintext login is disabled, use 993. Port 25 is for server-to-server delivery only and does not accept client logins. The certificate must be valid for `APP_DOMAIN`, otherwise clients will show a warning. Set up the DNS records below first, or other servers will mark your mail as spam.

## Required DNS records per domain

- **MX**: `example.com. MX 10 mail.example.com.`
- **A/AAAA**: `mail.example.com` (your `APP_DOMAIN`) pointing at the server.
- **PTR**: the server IP must resolve back to `APP_DOMAIN`. Set this with your hosting provider. Many servers reject mail without it.
- **SPF**: `example.com. TXT "v=spf1 mx ~all"`
- **DKIM**: `mail._domainkey.example.com. TXT` with the value shown in the admin panel (the selector is always `mail`).
- **DMARC**: `_dmarc.example.com. TXT "v=DMARC1; p=quarantine; rua=mailto:postmaster@example.com"`

## TLS certificates

Postfix and Dovecot read `/etc/letsencrypt/live/<APP_DOMAIN>/` from the host. After a renewal they have to be told, because they do not hot-reload certificates. `install.sh` adds a certbot deploy hook (`/etc/letsencrypt/renewal-hooks/deploy/mailserver.sh`) that does it. On a manual install put this command into a hook of your own:

```bash
docker compose restart postfix dovecot
```

## Cloudflare DNS sync (optional)

If a domain's DNS is hosted on Cloudflare, the panel can publish its mail DNS records for you. An administrator adds one or more Cloudflare API keys on the **API keys** page (one per Cloudflare account, so domains of several accounts work). Then, on **Domains**, click a domain and **Sync DNS via Cloudflare**: the panel looks for the domain's zone in the connected accounts, tries the one that served it last time first, and remembers the account. Without a key the button is disabled and you set DNS by hand (see "Required DNS records"). Any user who manages a domain can sync it, they never see the token.

### What it changes

For the selected domain `example.com`:

| Record | Name | Value | If something is already there |
|---|---|---|---|
| MX | `example.com` | `APP_DOMAIN`, priority 10 | Another provider's MX is **left untouched** and a warning is shown. Our MX is created next to it, or updated if it already points at `APP_DOMAIN`. |
| TXT (SPF) | `example.com` | `v=spf1 mx ~all` | An existing SPF is **kept** and reported, because it may list other senders. Other TXT records (site verification etc.) are never touched. |
| TXT (DKIM) | `mail._domainkey.example.com` | `v=DKIM1; k=rsa; p=<public key of the domain>` | Updated in place when the key differs. |
| TXT (DMARC) | `_dmarc.example.com` | `v=DMARC1; p=quarantine; rua=mailto:postmaster@example.com` | An existing policy is **kept**. |

Records are matched by content (`v=spf1`, `v=DKIM1`, `v=DMARC1`, the MX target), not just by type and name. All new records get TTL 3600. The sync never deletes anything, never creates zones and never touches the PTR record or the A/AAAA record of `APP_DOMAIN`. The result of every record (`created`, `updated`, `unchanged` or `kept`) is shown after the sync.

If another MX is reported, mail may still be delivered there. Remove it in Cloudflare yourself when all mail should come to this server.

### API token permissions

Create a **custom API token**, not the Global API Key.

1. Open <https://dash.cloudflare.com/profile/api-tokens>, then **Create Token**, then **Create Custom Token**.
2. Add exactly these permissions:

   | Resource type | Resource | Access | Used for |
   |---|---|---|---|
   | Zone | Zone | **Read** | Finding the zone by domain name (`GET /zones?name=`) |
   | Zone | DNS | **Edit** | Listing, creating and updating records (`/zones/{id}/dns_records`) |

3. Under **Zone Resources** choose **Include, Specific zone** and select only the domains this stack serves. Use "All zones" only if you really manage everything from here.
4. Optional but recommended: restrict **Client IP Address Filtering** to your server's IP and set a TTL (expiry date) you will remember to renew.
5. Create the token and copy it once. In the panel open **API keys**, press **Add Cloudflare key**, enter a name and the token. The panel checks it with Cloudflare, tells how many zones it sees and stores it encrypted with `APP_KEY`. It is not shown again, only the last four characters. Nothing goes into `admin/.env`.

Changing `APP_KEY` makes the stored tokens unreadable, add the keys again in that case. The **check** button on the API keys page tests a saved token, for example after it was revoked or expired.

Only **Zone Read** plus **DNS Edit** are needed. Do not add Account, SSL, Firewall or Workers permissions. "DNS Read" alone is not enough because the panel writes records.

### Verify the token by hand

The API keys page checks a token when you add it. To check one from a console:

```bash
export CLOUDFLARE_API_TOKEN=your-token
curl -s -H "Authorization: Bearer $CLOUDFLARE_API_TOKEN" \
  https://api.cloudflare.com/client/v4/user/tokens/verify
```

`"status":"active"` means the token is valid. To check that it sees your zone:

```bash
curl -s -H "Authorization: Bearer $CLOUDFLARE_API_TOKEN" \
  "https://api.cloudflare.com/client/v4/zones?name=example.com"
```

The response must contain one item in `result`.

### Requirements and common errors

- The domain must already be a zone in your Cloudflare account and the zone name must be exactly the mail domain. A mail domain like `mail.example.com` that lives inside the `example.com` zone is not found, because the lookup is by the exact name.
- `No Cloudflare zone found for ... in N connected account(s)`: the zone is in none of the connected accounts, or the token is not scoped to it, or it lacks **Zone Read**. Errors of single accounts are listed after it.
- `Authentication error` or HTTP 403: the token lacks **DNS Edit** for that zone, or it is expired or IP-restricted to a different address.
- `No Cloudflare API key is connected`: add a key on the API keys page (administrators only).
- The request goes through the public Cloudflare v4 API but was not tested against a live account in this repository, so try one domain first.

## Spam learning and filters

- **Spam learning**: when a message is moved or copied into Junk, in the webmail or any mail client, Dovecot hands it to rspamd as spam. A message moved out of Junk (not into Trash) is learned as not spam. rspamd's Bayes filter needs about 200 samples of each kind before it starts to score with them. The rspamd controller (port 11334) is not published and accepts the private Docker network without a password (`docker/rspamd/local.d/worker-controller.inc`), so do not publish that port without setting a password.
- **Filters**: Dovecot runs the global spam rule first (mail with `X-Spam-Flag: YES` goes to Junk and is not filtered further), then the user's own Sieve script. The scripts are stored per mailbox in `/var/mail/vhosts/.sieve/<domain>/<user>` inside the `vmail` volume and are edited over ManageSieve on port 4190, which is published on the host's loopback only (for the admin panel). Do not open it in the firewall.

## Time zone

Dates in the UI use `APP_TIMEZONE` from `admin/.env` (default `UTC`). The time picked in "Send later" is converted from the browser's time zone, so it is independent of this setting.

## Security notes

- `DOVECOT_MASTER_PASSWORD` logs in as any mailbox, over IMAP as well. Keep it long and secret, and rotate it if it leaks.
- Postgres is published on loopback only. Redis is not published at all.
- Received HTML is sanitized in the browser with DOMPurify and then shown in its own sandboxed iframe (no scripts, a CSP that allows only inline CSS and images), so the app's styles do not change the message and the message's `style` blocks and media queries do not change the app. Scripts, iframes, forms, SVG and MathML, event handlers and `javascript:` or `data:` links are removed. Inline styles stay (without `position` and `z-index`), links open in a new tab with `noopener noreferrer`. A fixed-width layout that is wider than the screen is scaled down to fit. Remote images are still loaded, so a sender can see that a message was opened. Attachments are served as downloads with `nosniff`.
- Webmail keeps the mailbox password only in an encrypted session value. Scheduled sending does not store passwords, it authenticates through the master user.
- Sign-in is by password or Google. Passwords are hashed, sign-in and reset are rate limited, and two-factor authentication is available. Registration is open only until the first user exists, after that every account is created by an administrator's invitation.
- Cloudflare API tokens are stored encrypted with `APP_KEY`, shown only as their last four characters and never sent to the browser. Two-factor secrets are encrypted the same way and recovery codes are stored as hashes. Invitation links hold a random token of which only a hash is stored.
- Only administrators see the Users and API keys pages and can invite, delete or promote users. Other users see just their own domains and mailboxes.
- The mail ports are open to the internet by design, so keep the host patched and consider fail2ban for Dovecot and Postfix.

## Notes and limitations

- **Local testing**: rspamd trusts private addresses and skips most checks for them, so self-addressed test mail often lacks `X-Spam-*` and `Authentication-Results` headers.
- **rspamd web UI** is not exposed. To use it, set a password with `docker compose exec rspamd rspamadm pw` and publish port 11334.
- **Backups**: back up the `pgdata` and `vmail` volumes, `docker/data/dkim` and `admin/.env` (the `APP_KEY` in it). Losing the DKIM keys means new keys and new DNS records, losing `APP_KEY` means two-factor secrets and Cloudflare tokens have to be set up again. `update.sh` also dumps the database to `/var/backups/mailserver` before every update.
- **Dashboard numbers**: domains, mailboxes, aliases, growth and scheduled mail come from the admin database. Message counts per mailbox are read from Dovecot over IMAP with the master user (one `STATUS` per folder, nothing is fetched or marked as read), cached for 60 seconds and refreshed every minute while the dashboard is open. Without `DOVECOT_MASTER_PASSWORD` they are not shown. "Inbox" and "Unread" count INBOX, "Total" counts every folder except Junk and Trash. Message traffic over time and real disk usage are not tracked.
- Draft attachments are not stored with the draft.
- The webmail is an admin convenience, not a self-service portal with its own accounts.
