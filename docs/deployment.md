# Deployment

How SYNAPSE runs outside a developer's machine: **one container image** holding the
web app and the ML inference service, configured entirely by environment variables,
with **Supabase** for the Postgres database and for uploaded files. The target it was
written for is DigitalOcean App Platform, but nothing in the image depends on it. See
[ADR 0061](./decisions/0061-one-container-image-with-supabase-for-data-and-files.md).

> Files: `Dockerfile`, `.dockerignore` and `docker/` at the repository root;
> `server/config/filesystems.php` (the upload disk); `server/.env.example` (the
> variables); `model/requirements-serve.txt` (the inference service's dependencies).

## What is in the image

The build context is the repository root. Only `server/` and `model/` go in; `docs/`,
`mobile/`, the tests, the notebooks and the training data are excluded.

| Process | Command | Notes |
| --- | --- | --- |
| `ml` | `uvicorn api.main:app` on `127.0.0.1:8001` | The inference service ([Promotion Readiness](./modules/promotion-readiness.md), [Performance Forecast](./modules/performance-forecast.md), [Attrition Risk](./modules/attrition-risk.md), [Model graduation](./modules/model-graduation.md)). Bound to loopback, so only Laravel can reach it. `ML_WORKERS` workers (default 1). Starts first. Off with `RUN_ML=false`. |
| `php-fpm` | `php-fpm --nodaemonize` | Listens on `127.0.0.1:9000`. `pm = ondemand`: workers are forked per request and exit after 30 s idle, at most `PHP_FPM_MAX_CHILDREN` (default 6). |
| `nginx` | `nginx -g "daemon off;"` | Listens on `$PORT` (default 8080). Two worker processes. |
| `queue` | `php artisan queue:work --tries=3 --max-time=3600` | Off with `RUN_QUEUE=false`. |
| `scheduler` | `docker/scheduler.sh`: `php artisan schedule:run` started on each minute | Off with `RUN_SCHEDULER=false`. Runs the end-of-day attendance close (hourly), clock-in reminders (every 15 minutes), closing expired job postings (daily) and deleting expired [data export](./modules/data-export.md) archives (hourly). |

`supervisord` runs all five in the foreground and restarts any that exit.

### Memory at idle

Measured on 2026-11-16 (local processes, the image's commands), with nobody using the
app:

| Process | Before | After |
| --- | --- | --- |
| `ml` (numpy, pandas, scipy, scikit-learn, the models) | ~178 MB, 37 threads | ~178 MB, 7 threads |
| `php-fpm` | master + 3–5 idle workers (~40 MB each) | master + at most one worker kept warm by the health check |
| `scheduler` | `schedule:work`, ~70 MB all day | a shell loop (~1 MB); PHP only while a run lasts |
| `queue` | ~70 MB | ~70 MB (kept: verification codes are queued mail) |
| `nginx` | one worker per *host* CPU | two workers |

What was changed and why:

- **PHP-FPM is `ondemand`.** Forking a worker from the master costs well under a
  millisecond and opcache is shared, so nothing is lost by not keeping idle ones.
- **The scheduler is a shell loop.** `schedule:work` kept a booted Laravel in memory to
  start `schedule:run` each minute; the loop starts it the same way without the
  resident process. Each run starts in the background, so a long one never delays the
  next.
- **Thread and allocator limits** (`OPENBLAS_NUM_THREADS`, `OMP_NUM_THREADS`,
  `MKL_NUM_THREADS` = 1, `MALLOC_ARENA_MAX` = 2). A container sees the host's CPUs, not
  the instance's, so numpy started a thread per host CPU and glibc kept arenas to
  match. Inference here is one small prediction at a time.
- **nginx runs two workers**, not one per host CPU.
- **The ML service can be left off** (`RUN_ML=false`) on an instance that doesn't use
  the predictive screens. It is the largest process; the screens then say the service
  isn't connected.

App Platform's memory graph also counts the kernel's file cache (the image's files once
read), which the kernel gives back under pressure; a figure that stays flat without
users is not a leak. Every process
logs to the container's stdout or stderr. The queue and the scheduler keep retrying
while the database is briefly unreachable at boot.

### Build stages

1. **`php-base`** — `php:8.6-fpm-trixie` with the extensions the app uses: `bcmath`,
   `exif`, `gd`, `gmp`, `intl`, `opcache`, `pcntl`, `pdo_pgsql`, `pgsql`, `zip`.
2. **`build`** — Composer (`--no-dev`) and `npm ci` + `npm run build`. It is built on
   the PHP image because Wayfinder's Vite plugin runs `php artisan wayfinder:generate`
   during the asset build. Generated route helpers and `node_modules` are removed
   afterwards.
3. **`python`** — `uv` installs **Python 3.14**, the interpreter the models were trained
   on, into `/opt/python`, and a slim venv at `/opt/ml-venv` from
   `requirements-serve.txt`. That file pins the same versions as `requirements.txt`, so
   the `joblib` artifacts load exactly as trained, but leaves out the notebook tooling.
4. **final** — `php-base` plus nginx, supervisor and curl, the production `php.ini`
   with `docker/php.ini` on top, the built app, the venv, and `model/api`,
   `model/synapse_ml` and `model/artifacts`.

### Runtime settings worth knowing

- **Uploads:** nginx accepts 55 MB bodies; PHP allows 50 MB files and 55 MB posts.
- **Long requests:** training an organisation's own model happens inside a web request
  (`ML_SERVICE_TRAIN_TIMEOUT`, 300 s), so PHP-FPM's `request_terminate_timeout` is 600 s
  and nginx's FastCGI read timeout matches. App Platform's own edge still cuts any
  request off at about 100 s, whatever the container allows. An assistant turn keeps
  inside that with its own time budget (`GEMINI_TURN_SECONDS`, 75 s; ADR 0086).
- **OPcache** never re-checks files (`validate_timestamps = 0`): the code cannot change
  inside a running container.
- **Only `index.php` executes.** Any other `.php` path is a 404, and dotfiles are denied.
  Vite's hashed assets under `/build/` are cached for good.
- **`clear_env = no`** in PHP-FPM, so the container's environment reaches the app.
- **Health check:** `GET /up` every 30 s, after a 60 s start period.

## Building and running

```bash
# From the repository root, on a machine that has trained model artifacts:
docker build -t earlkian8/synapse:latest .
docker run --env-file server/.env.production -p 8080:8080 earlkian8/synapse:latest
```

**The model artifacts are not in git.** `model/artifacts/` is ignored (the notebooks
generate it, and the training data is personal data that is never committed), but the
image copies the reference models from it. So the image must be built from a working
tree where the notebooks have been run, not from a fresh clone. That means a CI or
App Platform build from the repository alone would fail at
`COPY model/artifacts`. Build locally and push the image to a registry, then deploy
the image. Check that `model/artifacts/attrition/evidence.json` is there too (`python -m
synapse_ml.attrition.evidence` writes it): without it, attrition reasons still come with
their points but not with the survey's leave rates.

### What the entrypoint does

`docker/entrypoint.sh` runs before `supervisord`:

1. Refuses to start without `APP_KEY` (generate one with
   `php artisan key:generate --show`).
2. Normalises `RUN_QUEUE`, `RUN_SCHEDULER`, `RUN_MIGRATIONS` and `RUN_ML` to `true` or
   `false`, and defaults `PHP_FPM_MAX_CHILDREN` to 6.
3. Writes `$PORT` into the nginx config.
4. Creates the writable `storage/` and `bootstrap/cache` directories, in case they
   arrive on an empty volume, and hands them to `www-data`.
5. `php artisan optimize`, which caches config, routes, views and events from the
   runtime environment. Not `optimize:clear`: that would also empty the database cache
   store, whose table does not exist before the first migration.
6. `php artisan migrate --force`, unless `RUN_MIGRATIONS=false`.

## Configuration

The image sets these defaults; anything set on the platform overrides them:

| Variable | Default in the image |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `info` |
| `ML_SERVICE_URL` | `http://127.0.0.1:8001` |
| `PORT` | `8080` |
| `RUN_MIGRATIONS` / `RUN_QUEUE` / `RUN_SCHEDULER` / `RUN_ML` | `true` |
| `ML_WORKERS` | `1` |
| `PHP_FPM_MAX_CHILDREN` | `6` (for a 1 GB instance; about RAM ÷ 80 MB, less what the other processes use) |
| `OPENBLAS_NUM_THREADS` / `OMP_NUM_THREADS` / `MKL_NUM_THREADS` | `1` |
| `MALLOC_ARENA_MAX` | `2` |

Set these yourself (see `server/.env.example` for the full list):

| Group | Variables |
| --- | --- |
| App | `APP_KEY`, `APP_URL`, `TRUSTED_PROXIES` (the platform's load balancer, or `*`, so HTTPS and client IPs are read from forwarded headers), `SESSION_SECURE_COOKIE=true` (the sign-in cookie is then only ever sent over HTTPS; leave it unset only when serving plain `http://`, where a secure cookie would never come back) |
| Database | `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SSLMODE` |
| Files | the `SUPABASE_STORAGE_*` variables and `SUPABASE_EXPORTS_BUCKET` (below) |
| Mail | `MAIL_*` — verification codes, invitations and notifications are sent by email |
| Web push | `VAPID_SUBJECT`, `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY` |
| Assistant | `GEMINI_API_KEY`, optionally `GEMINI_MODEL` |

Sessions, the cache and the queue use the database (`SESSION_DRIVER`, `CACHE_STORE`,
`QUEUE_CONNECTION` = `database`), so the app needs no Redis.

## Supabase

### Database

Use the connection from **Supabase Dashboard → Connect → Session pooler**:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=aws-0-<region>.pooler.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres.<project-ref>
DB_PASSWORD=…
DB_SSLMODE=require
```

`DB_SSLMODE` is read by `config/database.php` (default `prefer`). The schema is
created by the entrypoint's `migrate --force` on first boot. `server/.env.example`
carries a local block and a commented Supabase block; keep exactly one uncommented.

### Storage

Every upload goes through the private `uploads` disk: profile and employee photos,
company logos, résumés, applicant and employee documents, certification files and
punch selfies. When `SUPABASE_STORAGE_BUCKET` is set, `config/filesystems.php` points
that disk at **Supabase Storage** through its S3-compatible API
(`league/flysystem-aws-s3-v3`). Otherwise it is `storage/app/private/uploads`.

```dotenv
SUPABASE_STORAGE_KEY=…        # Dashboard → Storage → S3 Connection
SUPABASE_STORAGE_SECRET=…
SUPABASE_STORAGE_REGION=…
SUPABASE_STORAGE_BUCKET=…     # a PRIVATE bucket
SUPABASE_STORAGE_ENDPOINT=https://<project-ref>.storage.supabase.co/storage/v1/s3
```

- The bucket must be **private** ([ADR 0087](./decisions/0087-uploads-are-private-to-their-workspace.md)).
  Nothing links to it: the app streams each file from `/files/{path}` (web session) or
  `/api/files/{path}` (app token). It does so only for somebody signed in to the
  workspace the file belongs to who may see its record, and answers 404 otherwise.
  Company logos are served from `/logos/{file}` to anybody, because the careers page
  shows them signed out.
- The S3 keys are server-side only and read the bucket whatever its setting.
- The disk uses path-style endpoints, and does not throw or report on a failed write
  (the same as the local disk).
- Nothing in the code names Supabase. Models store a path and ask `Uploads::url()` for
  a link, so switching between local files and the bucket needs no code change. Files
  already stored on one are not copied to the other.

### Data export archives

[Data Export](./modules/data-export.md) writes a ZIP of a whole workspace's records,
personal data included, so it gets a bucket of its own. Create a second bucket in
Supabase, leave it **private** (not Public), and name it:

```dotenv
SUPABASE_EXPORTS_BUCKET=…     # a PRIVATE bucket; uses the SUPABASE_STORAGE_* keys
```

`config/filesystems.php` points the `exports` disk at it. Nothing is ever served from it
by URL: every download streams through the app after checking who is asking. Unset, the
disk is `storage/app/private/exports` inside the container (see below). Archives are
kept for 7 days; the scheduler's hourly `data-export:prune` deletes them after that.

An archive is written in the PHP-FPM worker that served the request, after the response
has gone, within `request_terminate_timeout` (600 s). It needs no queue worker
([ADR 0066](./decisions/0066-data-export-a-copy-of-the-workspace-not-a-backup.md)).

## Things that do not survive a redeploy

The container's filesystem is thrown away on every deploy, and App Platform offers no
persistent volume. Three things are written there:

1. **Uploads, when Supabase Storage is off.** They land in `storage/app/public`
   inside the container. In production, set the `SUPABASE_STORAGE_*` variables.
2. **Data export archives, when `SUPABASE_EXPORTS_BUCKET` is unset.** A ready archive
   then disappears on redeploy; the screen shows it as expired the first time somebody
   tries to download it, and a new one can be prepared.
3. **Each organisation's own trained models.** Model graduation
   ([ADR 0046](./decisions/0046-model-graduation-trains-on-the-organisations-own-records.md))
   saves them to `/app/model/artifacts/local/<tenant>/…`. The `local_models` row in the
   database outlives the file. After a redeploy, scoring with an organisation's own
   model fails with a message saying the model is not available on the prediction
   service and suggesting a switch back to the general model. The general models ship
   inside the image and are unaffected. To recover, switch to the general model and
   train again.

### Running more than one instance

Each instance has its own inference service and its own copy of `artifacts/local`, so
a model trained on one instance is not on the others. Run **one instance**, or put
`model/artifacts/local` on shared storage first. If you do scale out, run the
scheduler on one instance only (`RUN_SCHEDULER=false` on the rest).

## The mobile app

The [mobile app](./modules/mobile-app.md) talks to the same server. Point it at the
deployment with `EXPO_PUBLIC_API_URL=https://<your-domain>/api` in `mobile/.env`.

## The admin portal

The [admin portal](./modules/admin-portal.md) is a static site in `admin/`, built and
hosted on its own like the landing page, not in the image. Build it with
`VITE_ERP_URL=https://<your-domain>`. On Vercel, `admin/vercel.json` holds the build,
the single-page fallback and the headers; set the project's Root Directory to `admin` and
`VITE_ERP_URL` in its environment variables. Its API ships with the image: after the first
deploy that includes ADR 0085's migration, create the first admin inside the running
container. The password is asked for at a hidden prompt:

```bash
php artisan admin:create you@example.com --name="Your Name"
```

`ADMIN_SESSION_LIFETIME` (minutes, default 480) and `ADMIN_IDLE_TIMEOUT` (default 30)
tune portal sessions. The scheduler prunes expired portal tokens daily. See
[`admin/README.md`](../admin/README.md) for the headers its host should send.

## Demo data

`fakerphp/faker` is a production dependency (it moved from `require-dev`), because the
seeders use it and the image installs Composer packages with `--no-dev`. So the demo
workspace can be seeded inside a running container:

```bash
php artisan db:seed --force
```
