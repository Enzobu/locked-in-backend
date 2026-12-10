# Locked In backend

API of the Locked In lockers (mobile app, back office and locker boards):
Symfony 7.4, API Platform 4, MariaDB, Redis, Apache, run with Docker Compose.

## Getting started

Requirements: [Docker](https://www.docker.com/) with the Compose plugin, and
[Make](https://www.gnu.org/software/make/manual/make.html) (optional: each
target is a plain `docker compose` command, see the `Makefile`).

```bash
make setup    # build, start, composer install, JWT dev keys, database + fixtures
```

A fresh clone needs no `.env.local`: `.env` holds every development default
(dev-only credentials of the local database and Redis, JWT dev passphrase...).
Put personal overrides (Stripe test key, Mailpit...) in `.env.local`.

The API is then on http://localhost:15436 (`/api/docs` for the Swagger UI,
`/health`), the locker WebSocket server on ws://localhost:15437. Test accounts:
[docs/test-accounts.md](docs/test-accounts.md).

Every published port listens on `127.0.0.1` only. To reach the API or the
WebSocket server from a phone or a locker board on the local network:
`export DEV_BIND_ADDRESS=0.0.0.0` before `make up`. Optional services:

| Service | Start | Port |
|---|---|---|
| phpMyAdmin (login form, credentials of `.env`) | `make pma` | 15435 (`PMA_PORT`) |
| Mailpit | `docker compose --profile mail up -d` | 15438 (`MAILPIT_UI_PORT`) |
| Stripe CLI (webhook forwarding) | `export STRIPE_SECRET_KEY=sk_test_...` then `docker compose --profile stripe up -d stripe-cli` | none |

Other targets: `make up`, `make down`, `make logs`, `make exec` (shell in the
Apache container), `make db-reset`, `make db-migrate`, `make test`,
`make down-volumes CONFIRM=yes` (deletes this checkout's database).
Security rules of the dev stack: [docs/security.md](docs/security.md).

## Architecture

The code is organised as a modular monolith (`Identity`, `Catalog`, `Booking`,
`Payment`, `Device`, `Shared`), each module split into `Domain`, `Application`
and `Infrastructure` layers. Boundaries are checked by deptrac, run locally before each push.
See [docs/architecture.md](docs/architecture.md).

The backend serves APIs only: there is no Twig back office or home page
(`/` returns a 404). Customers use `/api/*`, back-office users the admin API
under `/api/admin/*` (JWT from `POST /api/admin/login`). The API documentation
(Swagger UI) is at `/api/docs`, in dev only (#86). Test accounts are listed in
[docs/test-accounts.md](docs/test-accounts.md).

Reservation management in the back office (search, cancellation, refunds,
manual closing, audit trail, CSV export, #88) and locker incidents (#99) are
described in [docs/architecture.md](docs/architecture.md#gestion-des-réservations-88).

## Database

The schema is built by the Doctrine migrations only (`make db-reset`,
`make db-migrate`, `make test-init`), never by `doctrine:schema:update`. See
[docs/database.md](docs/database.md) to create a database or add a migration.

## Several worktrees in parallel

Each checkout can run its own stack (containers and database volume) by
setting a distinct Compose project name, and moving the host ports if needed:

```bash
export COMPOSE_PROJECT_NAME=locked-in-104 APACHE_PORT=25436 PMA_PORT=25435 LOCKER_WS_PORT=25437
make up && make test
```

Without these variables the default project `locked-in` is used, with ports
15436 (Apache), 15437 (locker WebSocket server) and, with the optional
`tools` and `mail` profiles, 15435 (phpMyAdmin) and 15438 (Mailpit,
`MAILPIT_UI_PORT`).

## Emails

Emails are queued with Messenger and sent by a worker (service
`messenger-worker`). In dev they are dropped unless Mailpit is started:
`docker compose --profile mail up -d` and `MAILER_DSN=smtp://mailpit:1025`
in `.env.local`. Provider, DNS (SPF, DKIM), templates and languages:
[docs/emails.md](docs/emails.md).

## Push notifications

Push notifications (reservation reminders, confirmation, cancellation) go
through Firebase Cloud Messaging, queued like the emails. They are disabled
until `FCM_CREDENTIALS` (base64 service account JSON) is set. Device tokens,
preferences and the list of notifications:
[docs/notifications.md](docs/notifications.md).

## Invoices and payouts

The platform invoices the customers (PDF emailed and downloadable, credit
notes for refunds) with the seller details from the `INVOICE_SELLER_*`
variables (dev placeholders in `.env`, required in production). Companies are
paid their share each month through Stripe Connect. Numbering, VAT, legal
mentions and payouts: [docs/invoicing.md](docs/invoicing.md).

## Locker WebSocket server

The locker boards connect to a separate long-running process,
`php bin/console app:locker:ws-server` (service `locker-ws`), which receives
the commands from the API through Redis (service `redis`). How to run it,
the protocol and the production requirements:
[docs/locker-websocket.md](docs/locker-websocket.md).

## Checks before each push

There is no automatic CI: run `make check` (tests, deptrac, PHP CS Fixer,
PHPStan, schema validation, container lint, `composer audit`) before pushing.
See [docs/quality.md](docs/quality.md).

## Production

The production image (`docker/prod/Dockerfile`) and stack (`compose.prod.yml`:
API, Messenger worker, locker WebSocket server, scheduler, MariaDB, Redis,
Caddy with TLS) are described in [docs/deployment.md](docs/deployment.md);
security settings (CORS, headers, proxies) in [docs/security.md](docs/security.md);
logs, error tracking (Sentry), backups, supervision and on-call in
[docs/operations.md](docs/operations.md).
