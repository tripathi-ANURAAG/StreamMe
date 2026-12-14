# StreamMe database

Artisan and the web front controller use Laravel 13, `config/database.php` and the root `.env`. The legacy SQL migrations and `public/migrate` runner have been replaced. No existing MySQL data is imported.

## Local setup

The supplied workspace has a seeded `database/database.sqlite`. On a new checkout use Composer and PHP 8.4.1+ with PDO SQLite, PDO MySQL or PDO PostgreSQL. Run these commands from the project root in PowerShell.

```powershell
composer install
npm.cmd ci
if (!(Test-Path .env)) { Copy-Item .env.example .env; php artisan key:generate }
if (!(Test-Path database/database.sqlite)) { New-Item database/database.sqlite -ItemType File }
php artisan migrate --seed
php artisan storage:link
php artisan test
php tests/database.php
php tests/web.php
php artisan serve
```

## Web interface

Serve the `public/` directory. The Blade layout loads local assets directly. Run `php artisan migrate` on an existing checkout to apply pending migrations, including `search_histories`, `sessions`, `cache` and `cache_locks`. The Feature tests and standalone web checks use in-memory SQLite. See [deployment instructions](../DEPLOYMENT.md) for production setup.

- Use `/register` or `/login`. Logout is a POST in the account menu. Registration creates an unverified account and channel. Configure [email delivery](../DEPLOYMENT.md#2-set-up-brevo) before signing up. Verify the emailed code at `/verify-otp` to sign in. Login supports email codes or a password with optional Remember me.
- Open `/profile` for account details, notification preferences, password changes and authenticator enrollment. Store the six one-use recovery codes separately. Verification and recovery use the Brevo HTTPS API when `BREVO_API_KEY` is present and authenticated SMTP otherwise. Email OTPs are stored as hashes in `email_otps`. A new code replaces the previous code after a 60-second cooldown. Codes expire after ten minutes or five incorrect entries.
- The home grid and `/search?q=...` support category filters and pagination. Personal feeds include `/subscriptions`, `/liked`, `/history`, `/playlists` and `/notifications`. Clearing history leaves analytics intact. A deleted comment with replies preserves the thread without displaying its former text.
- Create or select a channel at `/channels`. The current selection determines which channel receives an upload. Use `/studio/videos` for video details and `/studio/analytics` to see watch time, views, subscribers and top country.
- Use `/settings/channel` to switch and edit channels. Handles are lowercase and stored without the leading @. Avatars, covers and thumbnails accept JPG, PNG and WebP up to 5 MB within PHP upload limits. Avatars and covers live under `storage/app/private/images`.
- Open `/channel/{handle}` and its Videos, Playlists and About tabs. Public listings exclude private, unlisted and unpublished videos. Unlisted videos can be watched by direct link.
- `/studio` covers all the signed-in creator's channels. Likes exclude dislikes and comment counts include replies. Video deletion is a soft delete.

## Upload and playback

- Sign in and use `/upload` to post an MP4, WebM or MOV to the selected channel. FFprobe reads the duration. FFmpeg prepares seekable MP4 or WebM and creates a poster when no thumbnail is supplied. Processing runs during the upload request. The npm install provides both tools. To use system executables instead, set `FFMPEG_PATH` and `FFPROBE_PATH` in `.env`.
- `VIDEO_MAX_MB` defaults to 256. PHP's `upload_max_filesize` caps each file and `post_max_size` must allow both files plus the form. The upload page shows the effective limits. Check your web server's request size and timeout settings for larger files.
- Videos and thumbnails live in `storage/app/public/videos` and `storage/app/public/thumbnails`. Keep `public/storage` linked only to `storage/app/public/static`. A link to the whole public disk would bypass privacy checks. The `/video-media/{public_id}/{kind}` route checks access before returning a video or thumbnail and supports byte ranges.
- On `/watch/{public_id}`, playback counts once per video per session, including owner plays. Each signed-in play updates `/history`. The Save dialog manages membership in playlists available at `/playlists`. Autoplay is optional and remembered by the browser.

For PostgreSQL or MySQL 8, configure the commented DB settings in `.env.example` in your local `.env` and select a dedicated database. Check `php artisan migrate:status` before a reset. **`php artisan migrate:fresh --seed` drops every table on the selected connection.** Use it only on disposable data. `php artisan db:seed` refreshes reference data without adding accounts or engagement.

## Fixtures and checks

- Only countries and categories are seeded. A new database starts with no channels, videos, likes, subscribers or views. The upload tests use the clips in `tests/Fixtures`.
- `php tests/database.php` checks reference data, model relationships, constraints, counters and cascades in a rolled-back transaction.
- The navbar keeps the ten latest distinct queries in browser storage. Signed-in searches sync to `search_histories`. A removal applies to the current account.
- **Download** on the watch page saves the file and poster to browser Cache Storage and metadata to IndexedDB. While signed in, open `/downloads` on the same device and origin to play or remove a saved item. Reopen the library online at least every 29 days to refresh access. Clearing site data removes downloads.

## Model conventions

- `users` holds the account profile and channel defaults. `channels` holds each independent public identity. Select one with `$user->selectChannel($channel)`. Subscriptions link subscribers to channel IDs. A composite foreign key ties every video's channel to its uploader.
- `videos.category` references `categories.slug`. Duration is in seconds. `views` is the cached total of `video_views`. The history table holds one resume position per user and video.
- `likes` stores one boolean reaction per user and target. Create through `$video->likes()` or `$comment->likes()`. Morph aliases are `video` and `comment`. Generated foreign keys protect both targets, including on hard deletion. The per-video reply constraint prevents cross-video threads.
- Playlists use an ordered `playlist_video` pivot. User, channel, video and comment models support soft deletes. SQL cascades run on hard deletes only.
