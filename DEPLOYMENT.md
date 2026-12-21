# Pitstop Auto Hub deployment preparation

This guide prepares the current repository for a public deployment. No hosting account, domain, production database, or secret is configured in this repository, and this guide does not deploy the app.

## Architecture found in the repository

- One Git repository contains `frontend/` and `backend/`.
- `frontend/` is Vue 3 with Vite 8, Vue Router, Pinia, Axios, Tailwind CSS, and Lucide icons. Build with `npm run build`; Vite writes to `frontend/dist`.
- `backend/` is Laravel 12 with PHP 8.2 or newer. Its API is under `/api`; Laravel's health endpoint is `/up`, and the app also exposes `/api/health`.
- Axios uses `VITE_API_BASE_URL`, defaulting to `/api` for local development. Vite proxies that path to the local Laravel server during development. In production, set it to the hosted API origin plus `/api`.
- Authentication uses Laravel Sanctum personal access tokens in bearer `Authorization` headers. The frontend stores the token in browser local/session storage. It does not use Laravel's cookie-based SPA flow.
- The application is configured for MySQL in production. The local `.env` is intentionally not inspected or copied into this guide. Use a separate hosted database.
- External integrations include outbound email (Laravel mail), optional SMS (Brevo or TextBee), and filesystem storage for repair photos and database backup downloads. Queued email jobs and a daily customer reminder task are present.

## Frontend on Vercel

Create a Vercel project from this repository with these settings:

| Setting | Value |
| --- | --- |
| Root Directory | `frontend` |
| Framework preset | Vite |
| Install command | `npm install` (or Vercel default) |
| Build command | `npm run build` |
| Output directory | `dist` |
| Node.js | 20.19+ or 22.12+ |

Add this Vercel environment variable for Production (and Preview only if the preview backend is separately secured):

```text
VITE_API_BASE_URL=https://api.example.com/api
```

Replace the example with the backend's public HTTPS origin. `frontend/vercel.json` rewrites browser routes to `index.html`, so refreshing a nested Vue route continues to work. Do not set the variable to `localhost` in Vercel.

## Laravel backend and database

Use a Laravel-compatible PHP host. Laravel Cloud is the recommended fit because it provides Laravel deployment support and managed database, storage, queue, and scheduler options. A conventional PHP host or Render can also work if it provides the runtime and durable storage described below.

Runtime requirements:

- PHP 8.2+ (use a currently supported PHP version compatible with Laravel 12).
- Composer 2 and PHP extensions typically required by Laravel: `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, and `xml`. Also retain `bcmath` and `json` as required by the app/dependencies.
- Serve the Laravel `backend/public` directory as the web root. Do not expose the repository root or `backend/.env` over HTTP.
- Install production dependencies with `composer install --no-dev --prefer-dist --optimize-autoloader`.

Provision a hosted MySQL database and a least-privilege application user. Do not point production at a developer machine or use a local SQLite/MySQL instance. The migration files cover Laravel infrastructure and the workshop domain: users/employees, customers, vehicles, services, suppliers, parts, repair orders and service/parts pivots, invoices, payments and reversals, Sanctum tokens, stock adjustments, workshop settings, audit logs, parts requests, appointment waitlist, repair work sessions, repair photos, reminder deliveries, and walk-in support. Confirm the deployed database's migration state before applying migrations. Take a database backup first, then run `php artisan migrate --force`. Never use `migrate:fresh` or demo seeders on a database containing production records.

The local database migration state could not be queried from this workspace because its MySQL service is inaccessible here. Confirm it from the selected host before the first production migration.

## Backend environment variables

Configure these in the backend host's secret/environment settings; do not commit a production `.env`:

| Variable | Production value/purpose |
| --- | --- |
| `APP_NAME` | `Pitstop Auto Hub` or desired display name |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | Generate once with `php artisan key:generate --show`; store as a host secret and retain it across deploys |
| `APP_URL` | Public HTTPS backend URL |
| `FRONTEND_URL` | Public HTTPS Vercel production origin, without a path |
| `CORS_ALLOWED_ORIGINS` | Exact comma-separated frontend origins allowed to call the API, e.g. production origin and an explicitly needed preview origin |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Values supplied by the hosted MySQL provider; keep credentials in the provider's secret store |
| `FILESYSTEM_DISK` | A durable disk configured by the provider; see storage section |
| `QUEUE_CONNECTION` | `database` or a provider-managed queue; do not use `sync` for queued mail in production |
| `CACHE_STORE` | `database` or `redis`, matching configured services |
| `SESSION_DRIVER` | `database` or `redis` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Real mail provider settings; current example uses the `log` mailer and will not send customer emails |
| `SMS_DRIVER` and provider keys | Configure Brevo/TextBee only if SMS reminders are enabled; otherwise leave the integration disabled/logged |

`SANCTUM_STATEFUL_DOMAINS` is not needed for the current bearer-token API flow. Keep `CORS_ALLOWED_ORIGINS` exact and use HTTPS. CORS credentials are disabled because the frontend sends bearer tokens rather than cross-origin cookies.

## Uploads, backups, queues, and scheduled reminders

Repair photos and generated backup files now use Laravel's configured default filesystem disk. Configure a storage destination that persists across releases and restarts. A host-provided object storage service is preferable. If using S3-compatible storage, install and configure Laravel's Flysystem S3 adapter (`league/flysystem-aws-s3-v3`) as part of the backend dependency set; it is not currently included. If using local disk, attach a durable volume at the backend storage path and ensure the PHP process can write to it. An ephemeral container filesystem will lose uploaded photos and generated files.

Queued email classes need a running worker, for example:

```sh
php artisan queue:work --sleep=3 --tries=3 --timeout=90
```

Configure the host scheduler to run this every minute:

```sh
php artisan schedule:run
```

The app schedules customer reminders daily at 08:00 Asia/Manila. Confirm that the selected host's scheduler uses the app timezone and monitor failed jobs. Laravel database backups from the app are downloaded to a client; they are not a substitute for provider-managed database backups and restore drills.

## Security and production blockers

- Keep `.env` files, APP_KEY, database credentials, mail credentials, and SMS keys out of Git. The frontend `.gitignore` now ignores local env files while allowing `.env.example`.
- Create individual accounts with least-privilege roles; do not seed or publish demo credentials. The API applies backend authentication and role/permission checks, but review actual production users before opening the site publicly.
- Bearer tokens are held in browser storage, which can be read by injected scripts. Keep dependencies current, avoid unsafe HTML/script injection, and apply a restrictive Content Security Policy at the frontend host.
- **Real card payment is not ready for production.** The current payment flow has a demo/simulated card reference and does not process through a payment provider. Do not collect real card details or represent those transactions as settled until a PCI-compliant payment provider integration is implemented and tested.
- The selected backend host, domain, production database, storage service, mail provider, and secrets are not configured here. Those are required before public go-live.

## Deployment order and verification

1. Create the hosted MySQL database and a separate application account; enable provider backups and retain the connection details as secrets.
2. Create the Laravel backend service from this repository. Set its root/build/start configuration so the public web root is `backend/public`; set the PHP/Composer runtime and backend environment variables above.
3. Configure persistent file storage, queue worker, and once-per-minute scheduler. Set up a real mail provider if customer email is required.
4. Deploy the backend, then verify `https://<backend-host>/up` and `https://<backend-host>/api/health` return healthy responses.
5. Check the database migration state on the host, take a backup, and apply pending migrations with `php artisan migrate --force`. Do not run destructive reset commands.
6. Create the Vercel project with Root Directory `frontend`, build command `npm run build`, output `dist`, and set `VITE_API_BASE_URL` to `https://<backend-host>/api`. Redeploy after changing Vercel environment variables.
7. Add the final Vercel production origin to backend `FRONTEND_URL` and `CORS_ALLOWED_ORIGINS`; redeploy/restart the backend so config is refreshed.
8. Test the public site and a refreshed nested route, login/logout, Admin/Staff/Mechanic permissions, booking and walk-in creation, repair status updates, photo upload and retrieval, customer emails, reminders, and database-backed reports. Test with non-sensitive accounts and sample data only.
9. Leave card payment disabled for real customers until a payment gateway is integrated. Monitor backend logs, queue failures, database backups, and storage capacity before announcing the site publicly.

## Configuration added in this preparation

- `frontend/vercel.json`: SPA route fallback for Vercel.
- `frontend/.gitignore`: ignores local frontend env files while preserving example files.
- `frontend/package.json`: records supported Node versions for the Vite 8 toolchain.
- `backend/config/cors.php`: reads an explicit comma-separated origin allowlist and disables cookie credentials for bearer-token requests.
- `backend/.env.example`: documents MySQL and CORS settings without production secrets.
- Photo and backup file operations use the configured Laravel filesystem disk.
