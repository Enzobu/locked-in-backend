#!/usr/bin/env bash
# shellcheck disable=SC2016 # single-quoted commands are expanded inside the containers
#
# Database backups of the production stack (#95). See docs/operations.md.
#
#   docker/prod/backup.sh backup   dump the database into the restic repository,
#                                  then apply the retention policy
#   docker/prod/backup.sh check    restore the latest backup into a throwaway
#                                  MariaDB and check it (restore test)
#   docker/prod/backup.sh list     list the backups
#
# Run from the repository root on the server, by cron (docker/prod/ops.cron)
# or through `make prod-backup` / `make prod-backup-check`. The stack is
# selected with PROD_PROJECT and PROD_ENV_FILE, as for `make prod-*`.
#
# The dump (mariadb-dump --single-transaction: consistent, no lock) is
# streamed to restic (service `backup`, profile `ops`), which encrypts it
# (RESTIC_PASSWORD) and stores it in RESTIC_REPOSITORY: an off-site bucket in
# production. Nothing unencrypted is written to disk.

set -Eeuo pipefail

cd "$(dirname "$0")/../.."
# shellcheck source=docker/prod/ops-lib.sh
. docker/prod/ops-lib.sh

DATABASE="$(env_value MARIADB_DATABASE app)"
DUMP_FILE="/${DATABASE}.sql"
TAG="database"

restic() {
    prod_compose --profile ops run --rm -T backup "$@"
}

ensure_repository() {
    if ! restic cat config >/dev/null 2>&1; then
        log "Initializing the restic repository."
        restic init
    fi
}

do_backup() {
    local heartbeat
    heartbeat="$(env_value BACKUP_HEARTBEAT_URL)"
    trap 'ping_heartbeat "$heartbeat" fail "Database backup failed on $(hostname)"' ERR

    ensure_repository
    log "Dumping database ${DATABASE} into the repository."
    prod_compose exec -T database sh -c \
        'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --quick --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --databases "$MARIADB_DATABASE"' \
        | restic backup --stdin --stdin-filename "${DUMP_FILE#/}" --tag "$TAG" --host "$PROD_PROJECT"

    log "Applying the retention policy."
    restic forget --tag "$TAG" --host "$PROD_PROJECT" --prune \
        --keep-daily "$(env_value BACKUP_KEEP_DAILY 7)" \
        --keep-weekly "$(env_value BACKUP_KEEP_WEEKLY 5)" \
        --keep-monthly "$(env_value BACKUP_KEEP_MONTHLY 12)"

    trap - ERR
    ping_heartbeat "$heartbeat" "" "Database backup done"
    log "Backup done."
}

do_check() {
    local heartbeat
    heartbeat="$(env_value RESTORE_CHECK_HEARTBEAT_URL)"
    trap 'ping_heartbeat "$heartbeat" fail "Restore test failed on $(hostname)"; prod_compose --profile ops rm -fsv restore-test >/dev/null 2>&1 || true' ERR

    log "Checking the repository integrity."
    restic check

    log "Starting a throwaway MariaDB (service restore-test)."
    prod_compose --profile ops up -d --wait restore-test

    log "Restoring the latest backup of ${DATABASE}."
    restic dump --tag "$TAG" --host "$PROD_PROJECT" latest "$DUMP_FILE" \
        | prod_compose --profile ops exec -T restore-test sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot'

    local restored_sql="MYSQL_PWD=\"\$MARIADB_ROOT_PASSWORD\" exec mariadb -uroot -N -B ${DATABASE} -e \"\$1\""
    restored() {
        prod_compose --profile ops exec -T restore-test sh -c "$restored_sql" sh "$1" </dev/null
    }

    local tables migrations live_migrations
    tables="$(restored "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")"
    migrations="$(restored "SELECT COUNT(*) FROM doctrine_migration_versions")"
    live_migrations="$(prod_sql "SELECT COUNT(*) FROM doctrine_migration_versions")"
    log "Restored: ${tables} tables, ${migrations} migrations applied (live database: ${live_migrations})."
    log "Rows per table of the restored copy:"
    restored "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name" \
        | while read -r table; do
            printf '  %-32s %s\n' "$table" "$(restored "SELECT COUNT(*) FROM \`${table}\`")"
        done

    if [ "${tables:-0}" -lt 1 ] || [ "${migrations:-0}" -lt 1 ]; then
        log "ERROR: the restored database is empty."
        false
    fi
    if [ "$migrations" != "$live_migrations" ]; then
        # A deployment between the backup and now: not an error, but the
        # backup predates the current schema.
        log "WARNING: the latest backup has ${migrations} migrations, the live database ${live_migrations}."
    fi

    prod_compose --profile ops rm -fsv restore-test >/dev/null
    trap - ERR
    ping_heartbeat "$heartbeat" "" "Restore test passed: ${tables} tables, ${migrations} migrations"
    log "Restore test passed."
}

case "${1:-}" in
    backup) do_backup ;;
    check) do_check ;;
    list) restic snapshots --tag "$TAG" ;;
    *)
        echo "Usage: $0 backup|check|list" >&2
        exit 2
        ;;
esac
