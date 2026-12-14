# Deploy StreamMe on Render Free

Use a [Render Free web service](https://render.com/docs/free), [Neon Free PostgreSQL](https://neon.com/pricing) and [Brevo transactional email](https://www.brevo.com/pricing/). The Blueprint creates one Docker web service. You create the database and mail account separately. Stay within each provider’s free quotas.

**Keep copies of your uploads.** Render Free sleeps after 15 minutes of inactivity. The next request can take time to start. Render clears local files on sleep, restart or redeploy. The external database retains accounts, sessions, video details, comments and playlists. Video files, thumbnails, avatars and banners are temporary. A video whose file is gone shows an unavailable message. This setup suits a demo. Durable video hosting requires separate persistent media storage.

## 1. Create the database

1. Sign in to [Neon](https://console.neon.tech/) and create a Free project near your intended Render region.
2. Select **Connect**, choose your database and role, then turn **Connection pooling** off. Use a direct connection for migrations. See [Neon’s connection guide](https://neon.com/docs/get-started-with-neon/connect-neon).
3. Save the host, port, database, role and password privately. Use the hostname only, without a URL prefix or path. Use the original password from the dashboard, without URL encoding. The defaults are often `neondb` and `neondb_owner`. Use your actual values.

## 2. Set up Brevo

1. Create a free Brevo account and complete any account activation steps. Under **Settings → Senders, Domains & Dedicated IPs → Senders**, add and verify the address you want to use for `MAIL_FROM_ADDRESS`.
2. Open **Settings → SMTP & API → API Keys** and [generate an API key](https://help.brevo.com/hc/en-us/articles/209467485-Create-and-manage-your-API-keys) for StreamMe. Copy it immediately to a password manager. An existing Brevo SMTP key cannot be used for this field.
3. Use that key for `BREVO_API_KEY`. Signup, sign-in and password recovery send through [Brevo’s email endpoint](https://developers.brevo.com/docs/send-a-transactional-email) over HTTPS on port 443. Leave the SMTP fields out of Render. [Render Free blocks SMTP ports](https://render.com/articles/can-i-send-email-over-smtp-from-render).

## 3. Generate the Laravel key

From the project root on a computer with PHP 8.4.1+ and Composer, run the following. Skip the install if dependencies are already present.

```sh
composer install
php artisan key:generate --show
```

Save the entire output value including `base64:` as `APP_KEY`. Generate it once per new installation. Keep it stable and backed up. If restoring an existing database, reuse its application key. Keep all secrets out of Git, screenshots and support messages.

## 4. Launch on Render

### Recommended path with Neon

1. Click [Deploy to Render](https://render.com/deploy?repo=https://github.com/tripathi-ANURAAG/StreamMe) or open **New → Blueprint** in Render and select this GitHub repository, branch `main`. Use the root `render.yaml`.
2. Check that the preview shows one **Free** Docker web service with no disk. Choose an available name if prompted.
3. Enter the seven prompted values from steps 1–3. These are `APP_KEY`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `BREVO_API_KEY` and `MAIL_FROM_ADDRESS`. The Blueprint supplies the other settings including port 5432.
4. Apply the Blueprint. Wait for the deploy to become **Live**. Open the HTTPS URL shown on the service page.

### Manual setup or a different database

Choose **New → Web Service**, connect the GitHub repository, select `main`, **Docker** and **Free**. Leave the root directory blank and the Dockerfile path at `./Dockerfile`. Leave the Docker command unset, add no disk and set the health check path to `/up`. Under **Environment**, use **Add from .env** to paste the following after replacing every angle-bracket placeholder privately. Apply the appropriate database changes below before deploying.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=<entire-generated-key>
DB_CONNECTION=pgsql
DB_HOST=<direct-database-hostname>
DB_PORT=5432
DB_DATABASE=<database-name>
DB_USERNAME=<database-role>
DB_PASSWORD=<database-password>
DB_SSLMODE=require
SESSION_DRIVER=database
CACHE_STORE=database
EPHEMERAL_STORAGE=true
BREVO_API_KEY=<brevo-api-key>
MAIL_FROM_ADDRESS=<verified-sender-address>
MAIL_FROM_NAME=StreamMe
```

Render supplies `PORT` and `RENDER_EXTERNAL_URL` automatically. StreamMe uses these for the listener and public HTTPS URL. For a custom domain set `APP_URL` to the full HTTPS origin and redeploy. The startup script sets secure cookies, synchronous processing, stderr logging and production mode.

### Update an existing Render service or use a Neon URL

In Render, open **StreamMe → Environment → Edit**. Leave the local Laravel `.env` on `DB_CONNECTION=sqlite`. Changing Render does not copy local accounts or videos to Neon. Keep your existing `APP_KEY`, `BREVO_API_KEY` and `MAIL_FROM_ADDRESS` in Render.

For the separate fields in the Blueprint, copy the following database block and replace the placeholders using Neon **Connect** with pooling off. Remove old `DB_URL` and `DATABASE_URL` entries when using separate fields.

```dotenv
DB_CONNECTION=pgsql
DB_HOST=<direct-host-from-neon>
DB_PORT=5432
DB_DATABASE=neondb
DB_USERNAME=neondb_owner
DB_PASSWORD=<password-from-neon>
DB_SSLMODE=require
```

If you prefer one connection string on a manually configured service, use this database block instead. Paste the entire direct URI into the value field, keeping its encoded password and query parameters. Omit the `psql` command and surrounding quotes.

```dotenv
DB_CONNECTION=pgsql
DATABASE_URL=<direct-postgresql-uri-from-neon>
DB_SSLMODE=require
```

`DB_URL` is also supported and takes precedence over `DATABASE_URL`. Set just one. The URL overrides separate fields and its `sslmode` must require TLS. For stricter certificate and hostname verification use `verify-full` in both the URL and `DB_SSLMODE`. The startup script supplies the system CA bundle in that mode.

Choose **Save and deploy** with the latest GitHub commit. Render defaults to PostgreSQL when the driver is unset. Replace any old `DB_CONNECTION=sqlite` and `DB_DATABASE=/tmp/database.sqlite` settings. Set `SESSION_DRIVER=database` and `CACHE_STORE=database` as above. Verify the logs show successful migrations and open `/up`.

### Aiven Free PostgreSQL alternative

Create a free PostgreSQL service in [Aiven](https://console.aiven.io/). Copy its PostgreSQL connection details into the manual block, including the exact service port, database and username. Download the [project CA certificate](https://aiven.io/docs/platform/concepts/tls-ssl-certificates). In Render add a [Secret File](https://render.com/docs/configure-environment-variables) named `ca.pem` containing the complete PEM certificate. Set `DB_SSLROOTCERT=/etc/secrets/ca.pem` and `DB_SSLMODE=verify-full`.

### External MySQL alternative

[Aiven closed new free MySQL signups on 6 November 2026](https://aiven.io/changelog/507f8b1b-dd8f-4841-ac4a-940ac492b688). Aiven says remaining free MySQL services and backups will be deleted on 21 December 2026. Export any existing data before then. Switching database settings alone does not move existing records.

For an existing MySQL 8 provider, set `DB_CONNECTION=mysql` and replace the host, port, database, username and password with that provider’s values. Remove `DB_SSLMODE` and `DB_SSLROOTCERT`. Add `MYSQL_ATTR_SSL_CA=/etc/secrets/ca.pem` using the provider’s CA as a Render secret file. For a publicly trusted certificate, use `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt`. Use the hostname from the certificate. The client verifies the server identity.

## 5. Verify the release

- Check the deploy logs. The image includes PHP 8.4, PHP-FPM, Caddy, both PDO drivers and FFmpeg. On startup it creates writable directories, runs `php artisan migrate --force`, links only the static poster directory with `php artisan storage:link`, seeds countries and categories, then caches configuration, routes and views. Updates preserve existing records. Never run `migrate:fresh` against a live database.
- Check that `/up` returns HTTP 200 and `/` redirects a signed-out browser to `/login`. Register with an address you control and confirm the six-digit email code within ten minutes. Check **Transactional → Logs** in Brevo if it fails to arrive. A successful API response confirms acceptance only.
- Upload and play a short clip. PHP allows a 200 MB file and a 210 MB request. Free compute, FFmpeg processing and upstream limits can constrain large uploads further. After a restart, verify that the account and metadata remain accessible.
- Push future updates to `main` with auto-deploy enabled. Save and redeploy after changing secrets so Laravel rebuilds its configuration cache. Run `php artisan test` locally before pushing. Tests use isolated SQLite and simulated email requests.

## Troubleshooting

- **Database connection fails** — Check the hostname, port, password, CA path, provider network rules and database status. Use the direct hostname for Neon. Keep certificate verification enabled.
- **Brevo returns 401 or 403** — Check that the API key is current, the sender is verified, and any Brevo IP rules allow the service. HTTP 429 indicates a rate limit. An API error never triggers a second send over SMTP.
- **Moving from an existing paid service** — Back up its database, media and application key before changing any plan or disk. Create the new service separately. Confirm any data import and test it before retiring the old service. Creating this Blueprint does not cancel older services.
- **Using SMTP locally** — Leave `BREVO_API_KEY` empty in the private `.env`. Set `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtp`, `MAIL_HOST=smtp-relay.brevo.com`, `MAIL_PORT=587`, `MAIL_USERNAME` to the Brevo SMTP login, `MAIL_PASSWORD` to its SMTP key and `MAIL_FROM_ADDRESS` to the verified sender. Run `php artisan config:clear` after edits.
