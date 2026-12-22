# Deploying LearnBoard

LearnBoard runs as one Docker container: PHP 8.4 with FrankenPHP serves the site, and the Laravel scheduler runs alongside it (scheduled announcements every minute, automations hourly, reminders at 7:00 AM). It needs:

- **a MySQL or MariaDB database**;
- **a persistent disk mounted at `/app/storage`**, because uploaded lessons, attachments and submissions are kept there;
- **HTTPS**, because sign-in cookies are secure-only and offline mode needs it. Railway and Render provide HTTPS automatically.

The steps below use **Railway** because it gives all three in one place. Any host that runs a Dockerfile works the same way (Render, Fly.io, a VPS with Docker); see *Other hosts* at the end.

## 1. Before you start

- A Railway account (railway.com). The Hobby plan is enough for a pilot.
- The Railway CLI: `npm i -g @railway/cli`, then `railway login`.
- An **APP_KEY**. Run this once on your computer and keep the result secret:
  ```
  php artisan key:generate --show
  ```
- Decide the address, e.g. `learnboard.adssu.edu.ph`. You can start with the free `*.up.railway.app` address and add your own domain later.

## 2. Create the project

From the LearnBoard folder:

```
railway init                 # new project, e.g. "learnboard"
railway add --database mysql # a MySQL database in the same project
railway up                   # uploads this folder and builds the Dockerfile
```

`railway up` sends the folder minus what `.gitignore` and `.dockerignore` leave out, so `.env`, `vendor` and everything under `storage/app/private` (local uploads and backups) are not sent.

## 3. Add the disk

In the Railway dashboard, open the LearnBoard service, then **Settings → Volumes → New volume**, with mount path **`/app/storage`**. Without the volume, uploaded files disappear on every deploy.

## 4. Set the variables

Service → **Variables**. Copy the keys from `.env.production.example` and fill them in. The important ones:

| Variable | Value |
|---|---|
| `APP_KEY` | the key from step 1 |
| `APP_URL` | `https://your-address` |
| `TRUST_PROXIES` | `*` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from the MySQL service: `${{MySQL.MYSQLHOST}}`, `${{MySQL.MYSQLPORT}}`, `${{MySQL.MYSQLDATABASE}}`, `${{MySQL.MYSQLUSER}}`, `${{MySQL.MYSQLPASSWORD}}` |
| `SESSION_SECURE_COOKIE` | `true` |
| `MAIL_*` | your SMTP details, so password resets reach people |
| `REQUIRE_STAFF_2FA` | `true` (recommended) |

Then **Settings → Networking → Generate domain**, or add your custom domain and create the CNAME record it shows at your DNS provider.

Saving the variables redeploys. On each start the container runs the migrations, adds the base settings (school name, grading scale with the 50% base grade, colleges, programs and terms; nothing that already exists is changed), caches the configuration and starts the scheduler. `https://your-address/up` answers once it is ready.

## 5. Create the first super admin

The live site has **no default accounts and no demo data**. Create your own:

```
railway ssh
php artisan learnboard:admin you@adssu.edu.ph --name="Your Name"
```

It asks for a password (at least 12 characters). Use `--generate` to get a random one, shown once. Run the same command again to reset a super admin's password.

Sign in, accept the privacy notice, set up two-factor sign-in, then use **Settings** for the school details, Data Protection Officer contact and grading scale, and **Users / Import class list** to bring in teachers and students.

## 6. After going live

- **Google sign-in (optional):** in Google Cloud Console create an OAuth client and add `https://your-address/auth/google/callback` as a redirect URI, then set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET`.
- **Backups:** turn on Railway's MySQL backups, and back up the `/app/storage` volume, which holds student submissions. Both contain personal data under RA 10173: keep backups private and delete old ones on schedule.
- **Updates:** run `railway up` again from the folder. Migrations run by themselves.
- **Logs:** `railway logs`.
- **Test data:** never run `dummy:class` or `db:seed` (the demo seeder) on the live site. They create accounts with a known password.

## Other hosts

- **Render:** create a *Web Service* from the repository with runtime *Docker*, add a *Disk* mounted at `/app/storage`, use an external MySQL (Render offers PostgreSQL only; Aiven or another MySQL host works), and set the same variables. Run the admin command from the service's *Shell*.
- **VPS or university server:** `docker build -t learnboard .`, then
  `docker run -d --name learnboard -p 8080:8080 --env-file .env.production -v learnboard-storage:/app/storage learnboard`,
  behind Nginx or Caddy that terminates HTTPS. Create the admin with `docker exec -it learnboard php artisan learnboard:admin …`.
- **Without Docker** (plain PHP 8.4 hosting with SSH): run `composer install --no-dev`, point the web root at `public/`, set the variables in `.env`, run `php artisan migrate --force` and `php artisan db:seed --class=Database\\Seeders\\ProductionSeeder --force`, and add the cron entry `* * * * * cd /path/to/learnboard && php artisan schedule:run >> /dev/null 2>&1`.

## Vercel (demo or pilot only)

The repository includes `vercel.json` and `api/index.php` for Vercel's community PHP runtime (`vercel-php`, PHP 8.5). On Vercel, LearnBoard uses **Vercel Postgres (Neon)**. The test suite also passes on Postgres 17. Know the limits first:

- **Uploaded files are not kept.** Vercel's disk is read-only except `/tmp`, which is wiped. Lessons, attachments, submissions and file previews uploaded on Vercel disappear. Use Vercel for trying the app, not for a real semester.
- **Scheduled jobs run once a day** (Vercel Cron on the Hobby plan, 7:00 AM Manila) through `/internal/cron`, protected by `CRON_SECRET`. A scheduled announcement is published at the next run, not on the minute.

Steps:

1. **Project:** on vercel.com choose **Add New → Project → Import** `mbbolo-adssu/LearnBoard`, Framework preset **Other**, no build command.
2. **Database:** in the project, **Storage → Create Database → Neon (Postgres)** and connect it to the project. This adds `DATABASE_URL` and related variables. `vercel.json` already sets `DB_CONNECTION=pgsql`.
3. **Variables** (Settings → Environment Variables): `APP_KEY` (from `php artisan key:generate --show`), `APP_URL` (your `https://….vercel.app` address), `CRON_SECRET` (a long random string), `SESSION_ENCRYPT=true`, plus mail and Google settings if you use them.
4. **Tables and the first admin:** on your computer, copy the database address (`DATABASE_URL_UNPOOLED` from Storage → your database → `.env.local` tab), then run:
   ```
   DB_CONNECTION=pgsql DB_URL="postgresql://…" php artisan migrate --force
   DB_CONNECTION=pgsql DB_URL="postgresql://…" php artisan db:seed --class=Database\\Seeders\\ProductionSeeder --force
   DB_CONNECTION=pgsql DB_URL="postgresql://…" php artisan learnboard:admin you@adssu.edu.ph --name="Your Name"
   ```
5. **Redeploy** (Deployments → ⋯ → Redeploy). Every push to `main` on GitHub deploys again.

If something is missing, the site shows a setup page that names it: a missing variable, a wrong `APP_KEY`, a database it can't reach, or an empty database. The `X-LearnBoard-Build` response header shows which commit is live.

To use MySQL instead (TiDB Cloud, Aiven), set `DB_CONNECTION=mysql`, the `DB_*` variables and `MYSQL_ATTR_SSL_CA=/etc/pki/tls/certs/ca-bundle.crt`.
