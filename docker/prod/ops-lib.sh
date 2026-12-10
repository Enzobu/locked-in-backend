# shellcheck shell=bash disable=SC2016
# Shared helpers of the production operations scripts (backup.sh,
# monitor.sh, #95). Sourced, not run. Run the scripts from the repository
# root, on the server; they drive the stack through Docker Compose.
#
# PROD_PROJECT and PROD_ENV_FILE select the stack, as for `make prod-*`.

PROD_PROJECT="${PROD_PROJECT:-locked-in-prod}"
PROD_ENV_FILE="${PROD_ENV_FILE:-docker/prod/prod.env}"

if [ ! -f "$PROD_ENV_FILE" ]; then
    echo "Environment file $PROD_ENV_FILE not found (run from the repository root)." >&2
    exit 2
fi

prod_compose() {
    docker compose -p "$PROD_PROJECT" --env-file "$PROD_ENV_FILE" -f compose.prod.yml "$@"
}

# Value of KEY in the environment file (last definition, surrounding quotes
# removed), or the second argument when it is missing or empty. The file is
# never sourced: its values are not shell code.
env_value() {
    local value
    value="$(grep -E "^$1=" "$PROD_ENV_FILE" | tail -n 1 | cut -d= -f2- || true)"
    value="${value%\"}"; value="${value#\"}"
    value="${value%\'}"; value="${value#\'}"
    printf '%s' "${value:-${2:-}}"
}

log() {
    printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"
}

# Heartbeat of a dead man's switch (Healthchecks.io or compatible, see
# docs/operations.md): ping_heartbeat URL [fail] [message]. A missing URL
# disables it; a failed ping never fails the caller.
ping_heartbeat() {
    local url="$1" outcome="${2:-}" message="${3:-}"
    [ -n "$url" ] || return 0
    if [ "$outcome" = "fail" ]; then
        url="${url%/}/fail"
    fi
    curl -fsS -m 10 --retry 3 -o /dev/null --data-raw "$message" "$url" || log "WARNING: heartbeat ping to $url failed"
}

# SQL query on the production database, as root, tab-separated without
# headers. The password stays inside the database container.
prod_sql() {
    prod_compose exec -T database sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot -N -B "$MARIADB_DATABASE" -e "$1"' sh "$1" </dev/null
}
