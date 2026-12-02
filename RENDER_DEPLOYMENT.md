# Render demo deployment

The root `render.yaml` configures a Docker web service and a PostgreSQL database
in Singapore. Create it from Render with **New → Blueprint**, select this
repository and the `fix/local-usability-layout` branch, then review the two
services before applying the Blueprint.

## Data behavior

- The web container uses Render Postgres whenever `DB_URL` is present. SQLite is
  only the fallback for local container runs.
- Startup applies pending migrations and the idempotent account/facility seed.
- On the public Render URL, startup also runs the repeatable showcase scenario
  so the demo opens with connected users, donor interview records, donations,
  appointments, inventory, requests, releases, events, registrations, and alerts.
- Do not set `RESET_RENDER_DATABASE` or `RESET_RENDER_DATABASE_FORCE` for the
  Postgres service. Those switches affect only the SQLite fallback.
- Uploaded files use local storage. They are temporary on Render Free, so files
  uploaded after deployment can disappear after a restart or deploy. Use a
  persistent paid disk or object storage before relying on real uploaded records.

Render Free web services have ephemeral filesystems and can sleep while idle.
Free Render Postgres expires 30 days after creation and is deleted after its
grace period unless upgraded. This setup is for a short-lived demonstration;
choose a paid database before storing information that must be retained.

## Email

Render Free blocks outbound SMTP, including Gmail ports 465 and 587. Therefore
the Blueprint starts with `MAIL_MAILER=log`; it does not use the Gmail SMTP
password from a local `.env` file.

For actual Gmail delivery, follow [`docs/render-email.md`](docs/render-email.md)
to deploy and authorize the included Google Apps Script relay. Then set these
environment values on the Render web service:

```dotenv
MAIL_MAILER=google_script
GOOGLE_MAIL_RELAY_URL=https://script.google.com/macros/s/DEPLOYMENT_ID/exec
GOOGLE_MAIL_RELAY_SECRET=the-same-random-secret-used-in-Apps-Script
MAIL_FROM_ADDRESS=cbis.notifications.ph@gmail.com
MAIL_FROM_NAME=CBIS Notifications
QUEUE_CONNECTION=sync
```

The Gmail account owner must authorize the Apps Script send-mail permission.
Do not put the relay secret or Gmail app password in Git.
