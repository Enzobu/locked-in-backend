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
