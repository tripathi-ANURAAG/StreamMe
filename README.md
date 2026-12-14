# StreamMe

StreamMe is a Laravel video platform with email sign-in, channels, Creator Studio, playlists and offline playback.

[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/tripathi-ANURAAG/StreamMe)

The Render Free Blueprint uses Docker, external PostgreSQL and Brevo’s HTTPS email API. Prepare a Neon Free database, a verified sender, a Brevo API key and a stable Laravel application key before deploying.

**Media is temporary.** Uploaded videos and images disappear when Render Free sleeps, restarts or redeploys. The database retains accounts and video details.

- [Hosting instructions and smoke tests](DEPLOYMENT.md)
- [Local setup and database guide](database/README.md)
