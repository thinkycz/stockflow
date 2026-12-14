# StockFlow

StockFlow is an Inertia-first Laravel 13 inventory app for one company per deployment. A main administrator owns the catalog and stores; limited accounts work only with their assigned branch.

## Development

```sh
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer run dev
```

## Checks

```sh
npm run type-check
npm run build
composer test
make check
```

## Routes

- `/login`, `/forgot-password`, `/reset-password`
- `/dashboard`
- `/verify-email`
- `/settings`
- POST form actions: `/settings/profile`, `/settings/password`

Minimal API-compatible auth endpoints remain under `/api/v1/auth`, `/api/v1/me`, `/api/v1/password`, and `/api/v1/email_verification`.

There is no public registration endpoint. After migrating an empty database,
provision the single main administrator with a password entered through hidden
console prompts, then verify the production identity boundary:

```sh
php artisan stockflow:admin:bootstrap owner@example.com
php artisan stockflow:identity:diagnose
```

Demo seeders, including the old `test@test.com / password` account, are restricted
to `local` and `testing`. Development, staging, and production Make targets never
run seeders. An existing installation still using the demo credential must rotate
it before the production target can pass:

```sh
php artisan stockflow:admin:bootstrap test@test.com --rotate
```

Cookie-authenticated API clients must first call `GET /api/v1/csrf-cookie` with
credentials enabled, then copy the readable `XSRF-TOKEN` cookie into the
`X-XSRF-TOKEN` header on POST, PUT, PATCH, and DELETE requests. Authorization
bearer clients do not require this CSRF handshake.

Before a single-company migration, back up MySQL and run:

```sh
php artisan stockflow:migrate-single-company --dry-run
php artisan stockflow:backfill-inventory-consumption --dry-run
```

For an existing deployment, release the code before applying the new migrations,
take a database backup, and run the single-company dry-run and write command
first. Migration `2026_07_19_000007` deliberately stops when incompatible root
accounts remain. After migrations, run the inventory backfill dry-run; it
supports `--chunk=200` and resumable `--after=<session-id>` checkpoints.

Application documentation is maintained in [docs/application_documentation.md](docs/application_documentation.md).

## Existing production site

Run `make production` from the deployed release root as the deploy user. This
target assumes a single host with a working Laravel installation, PHP 8.3 CLI
with pcntl and Redis, MySQL 8, Composer, npm, the standard public/index.php
entry point, Supervisor and a once-per-minute scheduler. Provision fresh sites
and bootstrap the main administrator separately.

Before switching code, verify an off-host backup and restore, inspect all
pending migrations and rehearse their duration. Pause external writers and
let active requests and imports finish. Keep the hosting maintenance page
enabled during checkout and through the final smoke test. The target does
not fetch code, create backups, change secrets or edit host configuration.

Use the default Redis queue and the dedicated assistant queue, which also
processes bank PDFs. Set the following values in the production configuration
when using the standard worker timeouts.

```dotenv
QUEUE_CONNECTION=redis
REDIS_QUEUE=default
REDIS_QUEUE_RETRY_AFTER=240
WORKER_TIMEOUT=180
ASSISTANT_WORKER_TIMEOUT=150
AI_ASSISTANT_TIMEOUT_SECONDS=120
```

Check the actual Supervisor commands, including inherited environment and
positional overrides. Use `provision/supervisor/default.sh redis` and
`provision/supervisor/assistant.sh` from the application root, or equivalent
`artisan queue:work` processes with explicit `--queue=...` and `--timeout=...`.
The scripts and `provision/crontab/scheduler.sh` require `php8.3` on PATH.
Enable automatic restart and allow sufficient stop time for the longest job.
Configure cron to run the scheduler script every minute. Keep the assistant
enabled and the existing OpenRouter credentials configured.

```bash
sudo supervisorctl status
php artisan migrate:status
make production
```

The deploy user needs access to Supervisor and the worker command lines.
The defaults are `stockflow-worker:*` and `stockflow-assistant:*`. Substitute
the actual groups or single process names if different. SUPERVISORCTL accepts
a path to a site-specific executable wrapper for a custom socket or limited
privilege escalation. Do not run npm and Composer as root.

```bash
make production GENERAL_WORKERS='example-worker:*' ASSISTANT_WORKERS='example-assistant:*'
```

The target serializes releases, returns HTTP 503, enters Laravel maintenance
and stops both worker groups. It installs locked dependencies, builds Vite
assets, checks the manifest, verifies queue access and timeouts, runs all
pending migrations with an isolation lock and checks migration status and
identity. It rebuilds Laravel caches and starts fresh Supervisor processes.
Laravel resumes scheduling behind the HTTP maintenance response. The target
waits up to 120 seconds for a new assistant heartbeat and checks both running
worker groups again before removing that response. Scheduled jobs and queued
writes can resume during this private verification phase.

After success reload PHP-FPM according to the host's OPcache policy, check
`/up`, `/login`, identity, failed jobs and representative stock totals before
removing the hosting maintenance page. Refresh existing browser tabs. See the
[release checklist](docs/verification/2026-12-14/README.md) for additional
migration, queue and physical-device checks.

If deployment fails after the HTTP gate is created, keep traffic closed.
Inspect the failure, Supervisor status and logs. A missing heartbeat requires
checking cron, Redis and the assistant worker. A worker in FATAL state needs
its startup issue resolved before retrying. Check for partially applied MySQL
DDL before retrying a failed migration. Do not blindly roll back the database.
After fixing the issue rerun `make production`. The file
`storage/framework/stockflow-deploying` deliberately survives failure, so
`artisan up` alone cannot reopen traffic. If a hard kill leaves the directory
`storage/framework/stockflow-deploy.lock`, verify no deployment is active
before removing that empty directory with `rmdir`. For a code rollback keep
the hosting gate active, restore compatible code, assets and worker settings,
and verify readiness before clearing any remaining HTTP gate.
