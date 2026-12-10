# Database schema and migrations

The schema is built by the Doctrine migrations of `migrations/` only. Never use
`doctrine:schema:update --force` or `doctrine:schema:create`, in any
environment: a change that is not in a migration does not reach production.

- Engine: MariaDB 11.8 (`database` service of `compose.yml`), `server_version`
  set in `config/packages/doctrine.yaml`.
- `Version20261210110833` is the initial schema: every table mapped by the ORM
  plus `messenger_messages` (Doctrine transport of Symfony Messenger, created
  with `auto_setup=0`, so never on the fly). The later migrations apply on top.

## Create a database

Dev database (`DATABASE_URL` in `.env`, built from the dev credentials of the
Compose stack), from scratch, with fixtures:

```bash
make db-reset    # drop, create, doctrine:migrations:migrate, fixtures
make db-migrate  # apply the pending migrations only (after a pull)
```

Inside the container, the `dfl` alias does the same as `make db-reset`.

Test database (`app_test`):

```bash
make test-init   # drop, create, doctrine:migrations:migrate --env=test
make test
```

The functional tests also run `doctrine:migrations:migrate` once per run
(`AbstractApiTestCase`), so a pulled migration needs no manual step, and
`DatabaseSchemaTest` fails when the schema built by the migrations differs from
the mapping.

## Add a migration

1. Change the entities.
2. Generate the migration against a database that is up to date with the
   migrations (never one updated by `schema:update`):

   ```bash
   docker compose exec apache php bin/console doctrine:migrations:migrate -n
   docker compose exec apache php bin/console doctrine:migrations:diff --formatted
   ```

3. Read the generated file: give it a description, check the SQL (renames are
   generated as drop + add and lose data), add the data updates it needs. Write
   the `down()` or explain in it why the migration cannot be reverted.
4. Apply it, then check:

   ```bash
   make db-migrate
   make db-check    # empty test database, migrations only, schema:validate
   make test
   ```

`make db-check` is the proof that the migrations reproduce the schema:
`doctrine:schema:validate` must be green. `doctrine:migrations:diff` must then
answer `No changes detected in your mapping information`.

## Deployment

Run the migrations on every deployment, before the new code serves traffic:

```bash
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console doctrine:schema:validate
```

Back up the database first. There is no deployment pipeline in the repository
yet: this step belongs to it once it exists.

## Database created before #79

Before #79 the schema came from `doctrine:schema:update`, and three migrations
(`Version20260403095459`, `Version20260614211415`, `Version20260614220000`)
assumed tables that none of them created. They were replaced by the initial
migration. A database built that way must be aligned once (back it up first):

```bash
# 1. Forget the removed migrations, mark the initial schema as executed
php bin/console doctrine:migrations:version 'DoctrineMigrations\Version20260403095459' --delete -n
php bin/console doctrine:migrations:version 'DoctrineMigrations\Version20260614211415' --delete -n
php bin/console doctrine:migrations:version 'DoctrineMigrations\Version20260614220000' --delete -n
php bin/console doctrine:migrations:version 'DoctrineMigrations\Version20261210110833' --add -n

# 2. Show what still differs from the mapping (read only)
php bin/console doctrine:schema:update --dump-sql
```

Usually only `messenger_messages` is missing: create it with
`php bin/console messenger:setup-transports`. Anything else printed (for
example the old three indexes of `messenger_messages`) is run once by hand,
after review. Then:

```bash
# 3. Apply the later migrations (status normalization…), then check
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:schema:validate
```

Deleting a version that was never recorded does nothing. Dev
databases can simply be rebuilt with `make db-reset`.
