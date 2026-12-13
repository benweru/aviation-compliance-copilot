# Deploy AvCo on Render Free and Neon

This is a Docker web service on Render's free plan, with Postgres on Neon. The container listens on the port Render sets (`PORT`, otherwise 10000). Nothing in this file creates an account or deploys the app. Do that yourself when you are ready.

Local development does not use Docker. `php artisan serve` and your local Postgres stay as they are.

Cost for this path is free: a Render Free web service (`plan: free` in `render.yaml`) and Neon Free. The blueprint declares no paid addon.

## 1. Neon database

Create a Neon project in **AWS us-east-1 (N. Virginia)**, the same region as the Render service below. Neon offers the `vector` extension. The app's migration runs `CREATE EXTENSION IF NOT EXISTS vector`. Neon's owner role is allowed to do that. Use that role. Do not enable the extension by hand.

Copy the **direct** connection string, not the pooled one. The host must not contain `-pooler`. `render.yaml` documents that requirement.

The string looks like this:

```text
postgresql://USER:PASSWORD@ep-xxxx.eu-central-1.aws.neon.tech/neondb?sslmode=require
```

`sslmode=require` has to be there. Laravel reads query parameters on `DB_URL` and they override `config/database.php`. If the password contains `@`, `:`, `/`, or `#`, URL-encode it or the URL will not parse.

`DB_SSLMODE` on Render is `require` as a second lock. Locally that variable is unset, so the config stays `prefer` and the dev database does not need SSL.

## 2. Application key

Render cannot generate a Laravel key. On your machine, from this repo, run:

```text
php artisan key:generate --show
```

Copy the whole line, including `base64:`. You will paste it into Render as `APP_KEY`. Do not commit it.

## 3. Render blueprint

In the Render dashboard, create a Blueprint and point it at this repo. Render reads `render.yaml`.

- One web service, name `avco`
- Runtime Docker, plan free, region Frankfurt
- Health check path `/up` (Laravel's health route; it does not query the database)
- Dockerfile `./Dockerfile`

When Render asks for the `sync: false` values, fill them in:

| Variable         | What to paste                                                                              |
| ---------------- | ------------------------------------------------------------------------------------------ |
| `APP_KEY`        | The `base64:...` line from `key:generate --show`                                           |
| `APP_URL`        | `https://<service>.onrender.com`, no trailing slash                                        |
| `DB_URL`         | The Neon direct string, including `?sslmode=require`. The host must not contain `-pooler`. |
| `GEMINI_API_KEY` | Your Gemini key, or leave it empty                                                         |

The other variables are already in `render.yaml`: production, debug off, Postgres, sessions and cache in the database, logs to stderr, `QUEUE_CONNECTION=sync`, `AVCO_SEED_DEMO=true`, `AVCO_SHOW_DEMO_LOGINS=true`, `FILESYSTEM_DISK=local`.

`APP_URL` might not exist until the service has a hostname. Set it, then let the service start again. The start script rebuilds the config cache on every boot, so a restart picks up new variables. They are not baked into the image.

`.dockerignore` excludes `.env` (and `.env.*`). The image never contains your local key.

## 4. What happens on each boot

`docker/start.sh` runs as the non-root user `app`, then hands the process to FrankenPHP:

1. `php artisan config:cache`, `route:cache`, and `view:cache`
2. `php artisan migrate --force`, up to 5 tries, 5 seconds apart, because Neon's free compute is often asleep
3. If the `clauses` table is empty, `php artisan avco:ingest-regulations`
4. If `AVCO_SEED_DEMO=true` and there are no users, `php artisan db:seed --force`. The seeder goes through the workflow, so it writes the first audit events. Afterwards `php artisan avco:restore-demo-files` redraws any missing seeded PNG.

After the first deploy, open a Render shell and run `php artisan avco:audit-verify` (expect "Chain verified") and `php artisan avco:eval` (expect precision and recall 1.0). The audit table is append-only; re-seeding deletes applications but not audit events. 5. `frankenphp php-server` serves `public/` on `PORT` (or 10000)

The ingest command embeds clause text only when `GEMINI_API_KEY` is set (and `AVCO_AI_OFFLINE` is not true). With no key it still loads the clauses and full-text search works. The PDF it reads is `storage/app/regulations/kcaa-ln95-2018-personnel-licensing.pdf`, which is copied into the image. `pdftotext` comes from `poppler-utils`.

Ingest of this PDF currently stores 748 clauses. That number is the parser's result, not a constant in the code. With a key, the first boot embeds them in batches before the port opens, and the free Gemini tier pauses between batches. That first start can take several minutes. Later starts skip ingest because the rows are already in Neon.

If you add the key after the first ingest, boot will not embed again. From a Render shell run:

```text
php artisan avco:ingest-regulations
```

That keeps the existing rows and fills in embeddings that are still missing. It does not wipe clauses.

The queue connection is `sync` because the free plan has no worker that stays up. A compliance check runs inside the web request. PHP's `max_execution_time` in the image is 120 seconds (`docker/php-avco.ini`) so that call can finish.

## 5. Ephemeral disk

Render Free has no persistent disk. Everything under `storage/` is deleted when the service restarts, redeploys, or wakes from sleep. Neon is the part that lasts: users, applications, clauses, sessions, cache.

Uploaded applicant documents live on that disk (`FILESYSTEM_DISK=local`, which is `storage/app/private`). They vanish on restart. The database rows that point at them remain, so those downloads return 404 until the files exist again. On every boot `docker/start.sh` runs `php artisan avco:restore-demo-files`, which redraws each seeded PNG whose file is missing, using the `known_fields` stored on its row. It never deletes applications, and a second run does nothing. Applicant uploads cannot be redrawn.

The demo seeder is safe to run more than once. It does not duplicate the four accounts (`updateOrCreate` on email). It deletes every application (the database cascades documents, findings, and status changes) and deletes the `applications` directory, then creates the eight synthetic applications and their PNG files again. Clauses are left in place.

`docker/start.sh` runs that seeder only when `AVCO_SEED_DEMO=true` and the users table is empty. That is the first boot against an empty Neon database. A later restart still has those users, so it does not seed again and does not wipe a demo you were in the middle of. The seeded PNGs are redrawn by `avco:restore-demo-files`.

To regenerate the demo pictures, open a shell on the service and run:

```text
php artisan db:seed --force
```

That also removes any applications created after the last seed. If the Gemini key is set, the seeder's compliance checks call the model, so this can take a few minutes.

Demo passwords are `password` for all four accounts:

- `applicant@avco.test` (Brian Otieno Omondi, applicant)
- `applicant2@avco.test` (Faith Njeri Mwangi, applicant)
- `applicant3@avco.test` to `applicant8@avco.test` (one per remaining demo pilot, applicant)
- `inspector@avco.test` (Daniel Kiprop, inspector)
- `admin@avco.test` (Grace Wanjiku, admin)

`AVCO_SHOW_DEMO_LOGINS=true` prints three of those addresses on the login page: `applicant@avco.test`, `inspector@avco.test`, and `admin@avco.test`. It does not print `applicant2@avco.test`.

## 6. Free-plan limits worth knowing

- The service sleeps after about 15 minutes with no traffic. The next visit waits while a new container boots and Neon wakes. `docker/start.sh` retries `migrate` up to 5 times, 5 seconds apart, during that wake. This repo does not record a measured wake time.
- The first deploy is a different wait. If `clauses` is empty and a Gemini key is set, ingest embeds every clause before the port opens. That can take several minutes. Later boots skip ingest.
- Open the URL a few minutes before the demo, so either wait is already over.
- The Dockerfile comment sizes the image for Render Free's 512 MB. It sets `GOMAXPROCS=1` so FrankenPHP stays at two PHP threads.
- HTTPS stops at Render's proxy. `bootstrap/app.php` trusts that proxy (`trustProxies`), so the app still generates `https` URLs.
- The first Docker build is slow: it compiles PHP extensions, then runs `composer install` and `npm run build`.

## 7. Image layout

The Dockerfile has two stages.

The build stage is `php:8.4-cli-bookworm` plus Node.js 24 from NodeSource and Composer. One stage is enough because the Vite plugin shells out to `php artisan wayfinder:generate`, so Node alone cannot build the assets. It installs the PHP extensions, runs `composer install --no-dev --optimize-autoloader --no-interaction --no-scripts`, `npm ci`, and `npm run build`, then deletes `node_modules`. A throwaway `APP_KEY` in that stage lets Artisan boot. It is not the runtime key.

The final stage is `dunglas/frankenphp:1-php8.4`. It installs `pdo_pgsql`, `pgsql`, `gd`, `intl`, `zip`, and `bcmath`, plus `poppler-utils`. The seeder draws the demo PNGs with `imagettftext` and the fonts in `resources/fonts`. The Dockerfile does not install a system font package. The process user is `app`. The listen port is 10000 unless Render sets `PORT`.

## 8. Laravel Cloud

There is no Laravel Cloud config in this repo. Laravel Cloud can host this same Laravel app if Postgres has the `vector` extension. The migration runs `CREATE EXTENSION IF NOT EXISTS vector`.

The operator would set the same secrets (`APP_KEY`, `APP_URL`, a database URL with SSL, and `GEMINI_API_KEY`) and run the same Artisan steps (`php artisan migrate`, `php artisan avco:ingest-regulations`, `php artisan db:seed`).

The path this repo documents and boots is Render plus Neon.

## Google & GitHub sign-in

OAuth is optional. Leave the client IDs and secrets empty to hide the buttons on the login page.

Create OAuth apps and set these Render secrets (`sync: false` in `render.yaml`):

| Variable               | Where to get it                                                              |
| ---------------------- | ---------------------------------------------------------------------------- |
| `GOOGLE_CLIENT_ID`     | Google Cloud Console → APIs & Services → Credentials → OAuth client ID (Web) |
| `GOOGLE_CLIENT_SECRET` | Same OAuth client                                                            |
| `GITHUB_CLIENT_ID`     | GitHub → Settings → Developer settings → OAuth Apps                          |
| `GITHUB_CLIENT_SECRET` | Same OAuth app                                                               |

**Authorized redirect / callback URLs** (must match exactly):

- Production: `https://avco.onrender.com/auth/google/callback` and `https://avco.onrender.com/auth/github/callback`
- Local: `http://localhost:8000/auth/google/callback` and `http://localhost:8000/auth/github/callback`

Relative paths `/auth/google/callback` and `/auth/github/callback` are the defaults in `config/services.php`; Socialite resolves them against `APP_URL`.

**Scopes:** Google — `openid`, `email`, `profile`. GitHub — `user:email` (plus default read-only user scope).
