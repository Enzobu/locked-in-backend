.PHONY: build up logs stop restart exec init-symfony init db-migrate db-reset test-init db-check test \
	check tools cs cs-fix deptrac lint-container phpstan phpstan-baseline phpunit audit \
	prod-build prod-up prod-ps prod-logs prod-migrate prod-console prod-down rm-symfony rm-containers prune

build:
	docker compose --progress=plain build

up:
	docker compose up -d

logs:
	docker compose logs -f

stop:
	docker compose stop

restart: stop up

exec:
	docker compose exec apache /bin/bash

init-symfony:
	docker compose exec apache sh -c "./init-symfony.sh"

init: build up init-symfony

# Database schema: built by the migrations only, never by doctrine:schema:update
# (see docs/database.md).
CONSOLE = docker compose exec apache php bin/console

# Apply the pending migrations to the dev database
db-migrate:
	$(CONSOLE) doctrine:migrations:migrate --no-interaction

# Rebuild the dev database from scratch: migrations, then fixtures
db-reset:
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(CONSOLE) doctrine:database:create
	$(CONSOLE) doctrine:migrations:migrate --no-interaction
	$(CONSOLE) doctrine:fixtures:load --no-interaction

# Rebuild the test database from the migrations (the functional tests also apply
# pending migrations on their own)
test-init:
	$(CONSOLE) doctrine:database:drop --force --if-exists --env=test
	$(CONSOLE) doctrine:database:create --env=test
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --env=test

# Check that the migrations reproduce the mapped schema: empty test database,
# migrations only, then schema:validate
db-check: test-init
	$(CONSOLE) doctrine:schema:validate --env=test

# Run the PHPUnit test suite (unit + functional)
test:
	docker compose exec apache php vendor/bin/phpunit

# --- Local verification before each push (#81, see docs/quality.md) -------
# There is no automatic CI: `make check` runs every check in the apache
# container and stops at the first failure.
EXEC = docker compose exec -T apache
PHPSTAN = $(EXEC) php -d memory_limit=1G tools/phpstan/vendor/bin/phpstan
PHP_CS_FIXER = $(EXEC) php tools/php-cs-fixer/vendor/bin/php-cs-fixer

check: tools cs deptrac lint-container phpstan db-check phpunit audit
	@echo "make check: all checks passed"

# Install the quality tools (each in its own Composer project under tools/)
tools:
	$(EXEC) composer install -d tools/phpstan --no-interaction --no-progress --quiet
	$(EXEC) composer install -d tools/php-cs-fixer --no-interaction --no-progress --quiet

# Code style, without changing anything (make cs-fix applies the fixes)
cs:
	$(PHP_CS_FIXER) fix --dry-run --diff --show-progress=none

cs-fix:
	$(PHP_CS_FIXER) fix --show-progress=none

# Dependencies between modules and layers (deptrac.yaml)
deptrac:
	$(EXEC) vendor/bin/deptrac analyse --no-progress

# Service wiring of the test container; also compiles the container XML read by PHPStan
lint-container:
	$(EXEC) php bin/console lint:container --env=test

# Static analysis (phpstan.dist.neon). New errors fail; known ones are in phpstan-baseline.neon
phpstan: lint-container
	$(PHPSTAN) analyse --no-progress

# Rewrite phpstan-baseline.neon. Only after fixing errors: the baseline must only shrink
phpstan-baseline: lint-container
	$(PHPSTAN) analyse --no-progress --generate-baseline phpstan-baseline.neon --allow-empty-baseline

phpunit:
	$(EXEC) php vendor/bin/phpunit

# Security advisories of the locked dependencies. The API Platform advisories
# awaiting #68 are ignored in composer.json (config.audit.ignore), with their reason
audit:
	$(EXEC) composer audit --locked

# --- Production image and stack (#80, see docs/deployment.md) ---------------
# PROD_ENV_FILE holds the settings and secrets of the stack, on the server only.
# Staging: make prod-up PROD_PROJECT=locked-in-staging PROD_ENV_FILE=docker/prod/staging.env
PROD_PROJECT ?= locked-in-prod
PROD_ENV_FILE ?= docker/prod/prod.env
PROD_IMAGE ?= locked-in-backend
PROD_TAG ?= $(shell git rev-parse --short HEAD)
PROD_COMPOSE = docker compose -p $(PROD_PROJECT) --env-file $(PROD_ENV_FILE) -f compose.prod.yml

# Build the production image, tagged with the commit and "latest"
prod-build:
	docker build -f docker/prod/Dockerfile -t $(PROD_IMAGE):$(PROD_TAG) -t $(PROD_IMAGE):latest .

# Start or update the stack. The migrations run alone first: if they fail, make
# stops before any running container is replaced (a plain `up` would recreate
# app, then leave it stopped)
prod-up:
	$(PROD_COMPOSE) up -d --wait database redis
	$(PROD_COMPOSE) run --rm migrate
	$(PROD_COMPOSE) up -d --remove-orphans
	$(PROD_COMPOSE) ps

prod-ps:
	$(PROD_COMPOSE) ps -a

prod-logs:
	$(PROD_COMPOSE) logs -f --tail=100

# Run the migrations alone (they also run at each prod-up)
prod-migrate:
	$(PROD_COMPOSE) run --rm migrate

# Run a console command: make prod-console CMD="messenger:failed:show"
prod-console:
	$(PROD_COMPOSE) exec app php bin/console $(CMD)

# Stop the stack, keeping the volumes (database, certificates)
prod-down:
	$(PROD_COMPOSE) down

# Command to remove Symfony project files only
rm-symfony:
	docker compose exec apache sh -c \
	"rm -rf \
	./bin \
	./config \
	./migrations \
	./public/index.php \
	./src \
	./tests \
	./translations \
	./var \
	./vendor \
	./composer.json \
	./composer.lock \
	./symfony.lock \
	./phpunit.xml.dist \
	./.env \
	./.env.test \
	./.gitignore"

# Command to remove Docker containers and volumes
rm-containers:
	docker compose down -v

# Command to prune unused Docker data
prune:
	docker system prune -f --volumes
