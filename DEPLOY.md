# Deploy AvCo on Render Free and Neon

This is a Docker web service on Render's free plan, with Postgres on Neon. The container listens on the port Render sets (`PORT`, otherwise 10000). Nothing in this file creates an account or deploys the app. Do that yourself when you are ready.

Local development does not use Docker. `php artisan serve` and your local Postgres stay as they are.

## 1. Neon database

Create a Neon project in **AWS eu-central-1 (Frankfurt)**, the same region as the Render service below. Neon offers the `vector` extension. The app's migration runs `CREATE EXTENSION IF NOT EXISTS vector`. Neon's owner role is allowed to do that. Use that role.

Copy the **direct** connection string, not the pooled one. The host must not contain `-pooler`. Laravel migrations take a session lock, and the pooler (PgBouncer in transaction mode) drops that lock.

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

| Variable | What to paste |
| --- | --- |
| `APP_KEY` | The `base64:...` line from `key:generate --show` |
| `APP_URL` | `https://<service>.onrender.com`, no trailing slash |
| `DB_URL` | The Neon direct string, including `?sslmode=require` |
| `GEMINI_API_KEY` | Your Gemini key, or leave it empty |

The other variables are already in `render.yaml`: production, debug off, Postgres, sessions and cache in the database, logs to stderr, queue `sync`, demo seed on, demo logins shown.

`APP_URL` might not exist until the service has a hostname. Set it, then let the service start again. The start script rebuilds the config cache on every boot, so a restart picks up new variables. They are not baked into the image.

`.dockerignore` excludes `.env`. The image never contains your local key.

## 4. What happens on each boot

`docker/start.sh` runs as the non-root user `app`, then hands the process to FrankenPHP:

1. `php artisan config:cache`, `route:cache`, and `view:cache`
2. `php artisan migrate --force`, retried a few times because Neon's free compute is often asleep
3. If the `clauses` table is empty, `php artisan avco:ingest-regulations`
4. If `AVCO_SEED_DEMO=true` and there are no users, `php artisan db:seed --force`
5. `frankenphp php-server` serves `public/` on `PORT`

The ingest command embeds clause text only when `GEMINI_API_KEY` is set (and `AVCO_AI_OFFLINE` is not true). With no key it still loads the clauses and full-text search works. The PDF it reads is `storage/app/regulations/kcaa-ln95-2018-personnel-licensing.pdf`, which is copied into the image. `pdftotext` comes from `poppler-utils`.

There are about 750 clauses. With a key, the first boot embeds them in batches before the port opens, and the free Gemini tier pauses between batches. That first start can take several minutes. Later starts skip ingest because the rows are already in Neon.

If you add the key after the first ingest, boot will not embed again. From a Render shell run:

```text
php artisan avco:ingest-regulations
```

That keeps the existing rows and fills in embeddings that are still missing.

The queue connection is `sync` because the free plan has no worker that stays up. A compliance check runs inside the web request. PHP's time limit in the image is 120 seconds so that call can finish.

## 5. Ephemeral disk

Render Free has no persistent disk. Everything under `storage/` is deleted when the service restarts, redeploys, or wakes from sleep. Neon is the part that lasts: users, applications, clauses, sessions, cache.

Uploaded applicant documents live on that disk (`FILESYSTEM_DISK=local`, which is `storage/app/private`). They vanish on restart. The database rows that point at them remain, so those downloads 404 until the files exist again.

The demo seeder is safe to run more than once. It does not duplicate the four accounts (`updateOrCreate` on email). It deletes every application (the database cascades documents, findings, and status changes) and deletes the `applications` directory, then creates the eight synthetic applications and their PNG files again. Clauses are left in place.

`docker/start.sh` runs that seeder only when `AVCO_SEED_DEMO=true` and the users table is empty. That is the first boot against an empty Neon database. A later restart still has those users, so it does not seed again and does not wipe a demo you were in the middle of. The seeded PNGs are gone with the disk anyway.

To regenerate the demo pictures, open a shell on the service and run:

```text
php artisan db:seed --force
```

That also removes any applications created after the last seed. If the Gemini key is set, the seeder's compliance checks call the model, so this can take a few minutes.

Demo passwords are `password` for all four accounts:

- `applicant@avco.test`
- `applicant2@avco.test`
- `inspector@avco.test`
- `admin@avco.test`

`AVCO_SHOW_DEMO_LOGINS=true` prints those addresses on the login page.

## 6. Free-plan limits worth knowing

- The service sleeps after about 15 minutes with no traffic. The next visit waits for a new container and for Neon to wake up.
- Memory is 512 MB. The image pins FrankenPHP to two PHP threads so it fits.
- HTTPS stops at Render's proxy. `bootstrap/app.php` trusts that proxy, so the app still generates `https` URLs.
- The first Docker build is slow: it compiles PHP extensions, then runs `composer install` and `npm run build`.

## 7. Image layout

The Dockerfile has two stages.

The build stage is `php:8.4-cli-bookworm` plus Node.js 24 from NodeSource and Composer. One stage is enough because the Vite plugin shells out to `php artisan wayfinder:generate`, so Node alone cannot build the assets. It installs the PHP extensions, runs `composer install --no-dev --optimize-autoloader --no-interaction --no-scripts`, `npm ci`, and `npm run build`, then deletes `node_modules`.

The final stage is `dunglas/frankenphp:1-php8.4`. It installs `pdo_pgsql`, `pgsql`, `gd` (with FreeType, for the demo PNGs), `intl`, `zip`, and `bcmath`, plus `poppler-utils`. Fonts are the ones in `resources/fonts`, not a system font package. The process user is `app`. The listen port is 10000 unless Render sets `PORT`.
