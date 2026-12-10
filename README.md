# Docker AMP Symfony

The purpose of this template project is to provide a quick and easy way to get 
a Symfony project up and running with Docker. Ths project uses Apache, MySQL and
PHP.

## Architecture

The code is organised as a modular monolith (`Identity`, `Catalog`, `Booking`,
`Payment`, `Device`, `Shared`), each module split into `Domain`, `Application`
and `Infrastructure` layers. Boundaries are checked by deptrac, run locally before each push.
See [docs/architecture.md](docs/architecture.md).

The backend serves APIs only: there is no Twig back office or home page
(`/` returns a 404). Customers use `/api/*`, back-office users the admin API
under `/api/admin/*` (JWT from `POST /api/admin/login`). The API documentation
(Swagger UI) is at `/api/docs`. Test accounts are listed in
[docs/test-accounts.md](docs/test-accounts.md).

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
15436 (Apache), 15435 (phpMyAdmin), 15437 (locker WebSocket server) and,
with the optional `mail` profile, 15438 (Mailpit, `MAILPIT_UI_PORT`).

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
Caddy with TLS) are described in [docs/deployment.md](docs/deployment.md).

## Requirements

- [Docker](https://www.docker.com/)
- [Docker Composer](https://docs.docker.com/compose/)
- [Make](https://www.gnu.org/software/make/manual/make.html) (optional — [install `make` for Windows](https://stackoverflow.com/questions/2532234/how-to-run-a-makefile-in-windows))

## Usage

The first thing to do is to change a little bit the `compose.yml` file. You can
change the `MYSQL_ROOT_PASSWORD` and `MYSQL_DATABASE` environment variables to
whatever you want. You really should change the `name` of the container to
something more meaningful.

```diff
# compose.yml
- name: project-name
+ name: name-of-your-project
```

Then, you can run the following command if you have `make`.

It will:
- Build the containers
- Start the containers
- Create a new Symfony project in an empty directory
- Move the Symfony project to the root directory
- Remove the temporary project directory
- Warm up the Symfony cache

```bash
make init
```

### Or, step by step

You can run the following command to build the containers:

```bash
make build # or `docker-compose build` if you don't have `make`
```

An image with [PHP](https://www.php.net), [Apache](https://httpd.apache.org), [Composer](https://getcomposer.org) and [Symfony CLI](https://symfony.com/download) ready to use will be built.

After that, you can run the following command to start the containers:

```bash
make up # or `docker-compose up -d` if you don't have `make`
```

Apache should be ready to serve, but you don't have a Symfony project yet. You
can create one by entering the Apache container and running the following command:

```bash
make exec # or `docker-compose exec apache bash` if you don't have `make`
          # it will open a bash session inside the container
```

Then, you can create a new Symfony project in the root directory by running the `init-symfony.sh` script:

```bash
./init-symfony.sh
```

You can now access your Symfony project at `http://localhost:8080`.

Remember that every time you want to run a Symfony command, you should run it
inside the container thanks to the `make exec` command.
