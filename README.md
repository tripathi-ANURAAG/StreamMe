# StreamMe

StreamMe is a Laravel video platform with email sign-in, channels, Creator Studio, playlists and offline playback.

[![Deploy to Render](https://render.com/images/deploy-to-render-button.svg)](https://render.com/deploy?repo=https://github.com/tripathi-ANURAAG/StreamMe)

The Render Blueprint provisions a **paid Starter web service and a 5 GB disk**. Review pricing before approving. For Railway, [create a project](https://railway.com/new) from this GitHub repository on a plan with outbound SMTP, then attach a volume at `/data`.

Both hosts need four private settings on first deployment. Supply a stable Laravel `APP_KEY`, the Brevo SMTP `MAIL_USERNAME` and `MAIL_PASSWORD`, and a verified `MAIL_FROM_ADDRESS`. Keep them in the hosting dashboard.

- [Hosting instructions and smoke tests](DEPLOYMENT.md#railway-and-render)
- [Local setup and database guide](database/README.md)
