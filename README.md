# StreamMe

## [Open the live app → https://streammee.onrender.com/](https://streammee.onrender.com/)

> **First visit taking a while?** [Render Free](https://render.com/docs/free) puts the service to sleep after 15 minutes without traffic. The first request wakes it up, so the login page may take about a minute to appear.

StreamMe is a Laravel video platform where creators publish videos across multiple channels and viewers discover, discuss and save them for offline playback.

[Try the app](#try-the-app) · [Run locally](#run-locally) · [Run tests](#run-tests) · [Deploy](#deploy-on-render) · [Database guide](database/README.md)

## Try the app

1. [Create an account](https://streammee.onrender.com/register) and enter the six-digit code sent to your email. Returning users can [sign in](https://streammee.onrender.com/login) with a password or an email code.
2. Explore the home feed or search for a title, topic, channel or handle. A fresh installation starts with categories and countries only. If the feed is empty, publish a short clip to try the full workflow.
3. Open **Upload**, choose a video you have permission to share, select its visibility and publish it. StreamMe generates a poster if you skip the thumbnail.
4. Play the video, save it to a playlist, then open **Creator Studio** to see how the play is counted.

> **Keep your originals.** The live demo uses temporary storage. Render clears videos, thumbnails, avatars and banners on sleep, restart or redeploy. Account and video records remain in the external database, so a video page can outlast its media file.

## Features

| Area | What you can do |
| --- | --- |
| Discovery | Filter by category, search partial titles and descriptions, revisit recent searches and follow channels. |
| Playback | Seek through a video, toggle autoplay, copy a share link and explore related videos. A play counts once per video per session. |
| Community | Like or dislike videos, post comments and replies, subscribe to channels and check notifications. |
| Library | Manage playlists, revisit liked videos, clear watch history and save videos for offline playback. |
| Creator Studio | Switch channels, customize handles and artwork, edit video details and thumbnails, and review views, likes, comments and watch time. |
| Account security | Verify email, reset a password and enable authenticator-based two-factor authentication with recovery codes. |

### Visibility and offline access

StreamMe requires sign-in to browse and watch. **Public** videos appear in discovery, **unlisted** videos are accessible by direct link, and **private** videos are restricted to their owner. The [video policy](app/Policies/VideoPolicy.php) also controls editing and deletion.

Choose **Download** on a watch page, then open **Downloads** in the same browser and profile. The browser stores media in Cache Storage and metadata in IndexedDB. Reopen the library online periodically to refresh access. Clearing site data removes saved copies.

## How it works

- **Application** — PHP 8.4.1+, Laravel 13, Eloquent, Blade and JavaScript. The browser loads CSS and JavaScript directly from [public/assets](public/assets).
- **Media** — [VideoProcessor](app/Support/VideoProcessor.php) uses FFprobe to read duration and FFmpeg to prepare seekable playback and thumbnails. Uploads support MP4, WebM and MOV. Processing runs during the upload request.
- **Data** — SQLite is the local default. The Render Blueprint uses PostgreSQL with TLS, database-backed sessions and cache. MySQL is also supported.
- **Email** — [AccountMailer](app/Services/AccountMailer.php) sends codes through the Brevo HTTPS API when configured and uses SMTP when the API key is absent. Codes expire after ten minutes or five incorrect attempts. Resends have a 60-second cooldown.

## Run locally

Install PHP 8.4.1 or later in the PHP 8 series with PDO SQLite and Fileinfo, Composer, and Node.js with npm. The npm packages provide FFmpeg and FFprobe. You can skip `npm ci` if both executables are already available on your system path.

### 1. Install dependencies

```sh
git clone https://github.com/tripathi-ANURAAG/StreamMe.git
cd StreamMe
composer install
npm ci
```

### 2. Initialize a fresh checkout

These commands create missing files and preserve an existing local configuration. Generate the application key once for a new installation. Skip the key command if your existing `.env` already has an application key.

```sh
php -r "file_exists('.env') || copy('.env.example', '.env');"
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
```

The storage link exposes only the static poster directory. Keep this mapping intact so requests for uploaded media go through Laravel's access checks.

### 3. Configure email and start the server

Keep `DB_CONNECTION=sqlite` in your local `.env`. Before registering, set `BREVO_API_KEY` and `MAIL_FROM_ADDRESS` for a verified sender, or configure SMTP using the fields in [.env.example](.env.example). See the [email setup guide](DEPLOYMENT.md#2-set-up-brevo). Keep real credentials in your private environment.

```sh
php artisan config:clear
php artisan serve
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). The upload form shows the effective file limits. For larger clips, check PHP's `upload_max_filesize` and `post_max_size` as well as `VIDEO_MAX_MB`.

## Run tests

```sh
php artisan test
```

The [feature suite](tests/Feature) uses in-memory SQLite and simulated email delivery. It covers authentication, OTP expiry and retries, channel permissions, uploads, playback, discovery, community actions and deployment configuration. The video tests require FFmpeg and FFprobe.

For additional checks, run `php tests/web.php` for an isolated web workflow or `php tests/database.php` against a seeded **local development database**. The database check rolls back its test records.

## Deploy on Render

[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/tripathi-ANURAAG/StreamMe)

Follow [DEPLOYMENT.md](DEPLOYMENT.md) to prepare a Neon PostgreSQL database, a verified Brevo sender, an API key and a stable Laravel application key. Enter deployment secrets in Render.

The [Blueprint](render.yaml) provisions one free Docker web service. The [startup script](deploy/prepare.sh) runs migrations, creates the storage link, seeds reference data and caches Laravel configuration, routes and views. Caddy listens on Render's assigned port and forwards PHP requests to PHP-FPM.

After deployment, check `/up`, sign in and play a short upload. Add persistent media storage before relying on the service to retain uploaded files across deployments.
