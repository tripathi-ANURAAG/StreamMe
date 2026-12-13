# Deploy StreamMe

## Railway and Render

Use the GitHub repository’s `main` branch. The root Dockerfile provides PHP 8.4, PHP-FPM, Caddy, FFmpeg and FFprobe. The lock file requires PHP 8.4.1 or later. The service listens on the host’s `PORT` and serves only `public/`. The platform terminates TLS. Keep direct access to the container private because Laravel trusts the proxy for forwarded protocol, port and IP information.

### First deployment

1. Prepare a dedicated production `APP_KEY`. For a new installation run `php artisan key:generate --show` locally and copy the entire value including `base64:` into the host's secret settings. Keep it stable across releases and back it up with your data. Use the original key if restoring an existing database.
2. Set `MAIL_USERNAME`, `MAIL_PASSWORD` and `MAIL_FROM_ADDRESS` as described in [Brevo setup](#brevo-smtp-verification-and-password-recovery). Credentials stay in the platform dashboard. The image uses Brevo STARTTLS on port 587 by default.
3. Choose a hosting option below. Leave the build and start commands at their repository defaults.

| Host | Configuration |
| --- | --- |
| [Deploy to Render](https://render.com/deploy?repo=https://github.com/tripathi-ANURAAG/StreamMe) | Review the Blueprint’s paid Starter service and 5 GB persistent disk, enter the four settings above, then approve. The [free tier blocks port 587](https://render.com/articles/can-i-send-email-over-smtp-from-render) and lacks [persistent disks](https://render.com/docs/disks). |
| [Railway](https://railway.com/new) | Choose **Deploy from GitHub repo** and select StreamMe. Add the four variables, attach a [volume](https://docs.railway.com/volumes) at `/data` and generate a domain in Networking. Deploy or restart after attaching the volume and domain. Brevo SMTP needs [Pro or higher](https://docs.railway.com/networking/outbound-networking). |

The app reads its HTTPS URL from `RENDER_EXTERNAL_URL` or `RAILWAY_PUBLIC_DOMAIN`. For a custom domain, set `APP_URL` to the complete HTTPS origin and redeploy. Keep one replica with this disk-based setup. Leave Railway serverless sleep disabled for consistent response times. Cold starts, deployments and synchronous video processing still take time.

### Startup and checks

At runtime `deploy/start.sh` prepares the disk, runs migrations, links only the static poster folder, seeds reference data and caches Laravel configuration, events, routes and views. The database is `/data/database.sqlite` and uploads and sessions live under `/data/storage`. Back up the entire disk. Without a mounted disk, redeploys can discard data. Build steps never access production data.

- Check `/up` for HTTP 200. Open `/login` over HTTPS, confirm the styles load, and test a real email sign-in.
- Upload a short video and verify playback. Restart the service and check that the account and video are still present. PHP allows 200 MB per file and 210 MB for the whole request. An upstream proxy may enforce a smaller limit.
- For a host that supports Nixpacks, use `nixpacks.toml` with the same settings and disk. The Procfile uses the same startup script. The Docker-based Railway and Render services do not require Nixpacks.

## Self-managed Linux server

This runbook uses a single Linux server, Nginx, PHP-FPM, SQLite and system FFmpeg. The example site is `video.example.com`, the application lives in `/srv/streamme`, and PHP-FPM runs as `www-data`. Substitute the actual host, certificate files, service name and socket. Run application commands as the release owner, with sudo for system changes.

## 1. Verify the release before copying it

In a separate development or CI checkout, use PHP 8.4.1 or later, Composer 2, SQLite, and the bundled test media. Use the locked dependencies.

```sh
composer install --no-interaction --prefer-dist
npm ci
php artisan test
```

The suite uses in-memory SQLite, fake upload disks and isolated mail transports. The upload tests run real media tools. The small MOV and WebM test clips are one-second excerpts from `tests/Fixtures/earth.mp4`. The application serves CSS, JavaScript and SVGs directly from `public/assets`. There is no Vite build. npm supplies FFmpeg and FFprobe only. If both system tools are available, skip npm.

## 2. Prepare a clean production directory

Provision a TLS certificate, DNS, Nginx and PHP-FPM. Use the same PHP version for CLI and FPM. Enable PDO SQLite, fileinfo, mbstring, OpenSSL, cURL, DOM/XML, session and tokenizer. Enable file uploads and allow PHP to run `proc_open`. Install FFmpeg with H.264 encoding, AAC and WebM support, plus FFprobe.

Copy the release into `/srv/streamme`. Include the Composer manifest and lock, Artisan, app, bootstrap, config, database migrations and seeders, resources, routes, `public/index.php`, `public/assets`, `public/streamme-sw.js`, `.env.example` and `storage/app/public/static/poster.svg`. Exclude local secrets, SQLite databases, uploads, logs, generated caches, `public/storage`, `vendor`, `node_modules` and tests. Preserve existing production data on subsequent releases.

```sh
cd /srv/streamme
php -v
command -v ffmpeg ffprobe
ffmpeg -hide_banner -encoders | grep libx264
ffprobe -version
mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
  storage/framework/views storage/logs storage/app/private storage/app/public/videos \
  storage/app/public/thumbnails
test -s storage/app/public/static/poster.svg
sudo install -d -o "$(id -un)" -g www-data -m 2770 /srv/streamme-data
touch /srv/streamme-data/database.sqlite
sudo chgrp -R www-data storage bootstrap/cache /srv/streamme-data
sudo chmod -R g+rwX,o-rwx storage bootstrap/cache /srv/streamme-data
sudo find storage bootstrap/cache /srv/streamme-data -type d -exec chmod g+s {} +
umask 0022
test -f .env || cp .env.example .env
sudo chgrp www-data .env
chmod 640 .env
```

The web worker needs read access to the code and write access to the runtime directories above. SQLite also writes journals beside its database. Keep `storage/app`, the database and the application key persistent across releases. Back them up together before upgrades.

## 3. Configure the environment

Edit `.env` and replace the sample hostname, mail credentials and executable paths. The example assumes SMTP with STARTTLS on port 587. Use the settings from your mail provider. Configure an authenticated SMTP account for every installation.

```dotenv
APP_NAME=StreamMe
APP_ENV=production
APP_DEBUG=false
APP_URL=https://video.example.com
APP_KEY=
LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=sqlite
DB_DATABASE=/srv/streamme-data/database.sqlite
DB_FOREIGN_KEYS=true

CACHE_STORE=file
SESSION_DRIVER=file
SESSION_EXPIRE_ON_CLOSE=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_ENCRYPT=true
QUEUE_CONNECTION=sync

MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=smtp-relay.brevo.com
MAIL_PORT=587
MAIL_TIMEOUT=8
MAIL_USERNAME=replace-with-brevo-login
MAIL_PASSWORD="replace-with-brevo-smtp-key"
MAIL_FROM_ADDRESS=accounts@video.example.com
MAIL_FROM_NAME=StreamMe

VIDEO_MAX_MB=200
FFMPEG_PATH=/usr/bin/ffmpeg
FFPROBE_PATH=/usr/bin/ffprobe
```

### Brevo SMTP, verification and password recovery

1. Set up the sending domain and sender in Brevo. Set `MAIL_FROM_ADDRESS` to that verified address. This is the address your users see.
2. Follow [Brevo's SMTP setup](https://help.brevo.com/hc/en-us/articles/7924908994450-Send-transactional-emails-using-Brevo-SMTP). Open **Settings → SMTP & API → SMTP**. Copy the exact **Login** value into `MAIL_USERNAME`. Some accounts use a generated address ending in `@smtp-brevo.com`. Set `MAIL_PASSWORD` to the SMTP key for that account. Keep it private. An API key or dashboard password will fail.
3. Set `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtp`, `MAIL_HOST=smtp-relay.brevo.com` and `MAIL_PORT=587`. Allow outbound TCP to the relay and keep the PHP CA trust store current. The app requires TLS.
4. After changing settings, run `php artisan config:clear`. On production, run `php artisan optimize` and reload PHP-FPM. During local development restart `php artisan serve` if already running.
5. Test signup with an inbox you control. Check the inbox and spam folder, then enter the six digits in the same browser. Request another code after 60 seconds. Only the latest code works, for ten minutes and up to five wrong entries. Test passwordless login, password login and password recovery separately. Authenticator-enabled accounts also require their authenticator or a recovery code.
6. For [SMTP 535](https://help.brevo.com/hc/en-us/articles/115000188150-Troubleshooting-Issues-with-Brevo-SMTP), recheck the SMTP Login and SMTP key pair. For 525, review authorized server IPs in Brevo. After fixing settings, repeat step 4 and retry from the verification page. If Brevo accepted a message but it hasn’t arrived, check [Transactional → Logs](https://help.brevo.com/hc/en-us/articles/208858829-Review-your-transactional-email-reports) for delivery status and sender verification errors.

File sessions and the file rate limiter assume a single server. Use shared session and cache stores with atomic locks when scaling to multiple servers. The session cookie expires on browser close. **Remember me** adds a separate persistent cookie until logout or revocation. Use HTTPS and secure cookies in production.

For MySQL, provision a dedicated database and user, enable PDO MySQL and use the MySQL variables in `.env.example`. Set `DB_DATABASE` to the database name. The verified release path uses SQLite.

```sh
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
composer check-platform-reqs --no-dev
umask 0007
php artisan config:clear
php artisan about --only=environment
```

Confirm the environment reads **production** and debug is off. Keep the same shell for Artisan commands so generated runtime files remain group-writable. **Only on the first installation**, with an empty `APP_KEY`, generate the key and store it in your secret backup.

```sh
php artisan key:generate --force
```

Keep the existing key on upgrades and restores. Changing it can make stored authenticator secrets and recovery codes unreadable.

## 4. Configure upload limits and routing

In the FPM `php.ini` for the site, allow room for a 200 MB video, a 5 MB thumbnail and multipart data. Configure a writable upload temporary directory with enough free space for the input and processed output.

```ini
file_uploads = On
upload_max_filesize = 200M
post_max_size = 210M
max_input_time = 300
max_execution_time = 300
memory_limit = 256M
display_errors = Off
log_errors = On
```

If the FPM pool has a request termination timeout, set `request_terminate_timeout = 330s` or higher. Processing is synchronous. The media processor allows up to 180 seconds for the main conversion. Set any proxy or CDN body and timeout limits accordingly.

Use this Nginx server configuration with your actual TLS files and FPM socket. Serve only the `public` directory.

```nginx
server {
    listen 80;
    server_name video.example.com;
    return 301 https://video.example.com$request_uri;
}

server {
    listen 443 ssl;
    server_name video.example.com;
    ssl_certificate /etc/letsencrypt/live/video.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/video.example.com/privkey.pem;
    root /srv/streamme/public;
    index index.php;
    client_max_body_size 210m;
    client_body_timeout 300s;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /streamme-sw.js {
        default_type application/javascript;
        add_header Cache-Control "no-cache";
        try_files $uri =404;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_param HTTPS on;
        fastcgi_read_timeout 330s;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
    }

    location ~ \.php(?:/|$) { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
```

## 5. Initialize data and cache Laravel

Run the following from the application root before opening traffic. Verify the target database and environment first. The seeder only populates countries and upload categories in every environment. The OTP migration retires previous verification codes. Existing accounts, videos and metrics are preserved. Unverified users need to verify their email with a new code.

```sh
php artisan migrate --force
php artisan db:seed --force
php artisan migrate:status
php artisan storage:link
test "$(readlink -f public/storage)" = "$(realpath storage/app/public/static)"
php artisan optimize
php artisan about
sudo nginx -t
sudo systemctl reload php8.5-fpm
sudo systemctl reload nginx
```

**Check the link target before going live.** Only `storage/app/public/static` belongs under `public/storage`. If an old link exists, inspect it before replacing it. Linking the entire public disk would expose private videos and thumbnails. Laravel checks permissions and serves range requests at `/video-media/{public_id}/{kind}`. No queue worker is required for the current synchronous workflow.

## 6. Smoke test and update

```sh
curl -fsSI https://video.example.com/
curl -fsSI https://video.example.com/login
curl -fsSI https://video.example.com/assets/css/streamme.css
curl -fsSI https://video.example.com/storage/poster.svg
curl -fsSI https://video.example.com/streamme-sw.js
curl -fsSI https://video.example.com/downloads/offline
```

Offline downloads require HTTPS or localhost and a browser with service worker, Cache Storage and IndexedDB support. Serve `/streamme-sw.js` at the origin root with a JavaScript MIME type. When releasing updated offline assets or markup, increment the shell version in that file. Keep media responses uncompressed with their original Content-Length header so the progress indicator can track bytes.

1. In a new private window, confirm `/` redirects to `/login`. Register, verify at `/verify-otp`, confirm the home feed opens and test password recovery.
2. Upload a short public video, search by partial title, remove the search from the dropdown, play the video, seek and reload. Confirm the view increments once and the video appears in history.
3. From a second account, subscribe, react, reply and save to a playlist. Set the upload to private and confirm that the second account loses access to the watch page, video and thumbnail.
4. While signed in, click **Download** and wait for **Downloaded**. Open `/downloads`, take the browser offline, reload, play, seek and delete the saved copy. Reconnect afterward.
5. Check `storage/logs`, PHP-FPM and Nginx logs. Keep a database backup and a copy of the last working release.

For updates, use a maintenance window or prepare an inactive release. Preserve the production `.env`, key and persistent data. Install locked dependencies, clear stale configuration, migrate, verify the storage link, run `php artisan optimize` and reload PHP-FPM. Rebuild cached configuration after environment changes. If verification fails, restore the prior release and its compatible database backup before resuming traffic. Never run `migrate:fresh` or test scripts on production data.
