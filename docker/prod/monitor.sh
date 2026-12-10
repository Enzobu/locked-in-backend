#!/usr/bin/env bash
#
# Supervision of the production stack (#95). See docs/operations.md.
#
#   docker/prod/monitor.sh
#
# Run every 5 minutes by cron on the server (docker/prod/ops.cron), or by
# `make prod-monitor`. Checks, from the server itself:
#
#   - the public health check https://<API_DOMAIN>/health (DNS, TLS, Caddy,
#     Apache, PHP, database);
#   - every long-running service is running, and healthy when it has a
#     health check (app, locker-ws, database, redis);
#   - the Messenger failure queue is empty (emails or jobs that failed after
#     their retries);
#   - no active locker board is offline (silent for longer than
#     LOCKER_DEVICE_OFFLINE_AFTER);
#   - no Stripe webhook was refused in the last MONITOR_WEBHOOK_WINDOW
#     (audit log of the API).
#
# Prints one line per check and exits 1 if one fails. With
# MONITOR_HEARTBEAT_URL (Healthchecks.io or compatible), each run pings it
# (success) or its /fail endpoint with the report: the alert is raised by
# Healthchecks, also when the server stops sending anything.

set -Euo pipefail

cd "$(dirname "$0")/../.." || exit 2
# shellcheck source=docker/prod/ops-lib.sh
. docker/prod/ops-lib.sh

SERVICES="app worker locker-ws scheduler cron caddy database redis"
HEALTH_URL="${MONITOR_HEALTH_URL:-$(env_value MONITOR_HEALTH_URL "https://$(env_value API_DOMAIN)/health")}"
OFFLINE_AFTER="$(env_value LOCKER_DEVICE_OFFLINE_AFTER 180)"
WEBHOOK_WINDOW="$(env_value MONITOR_WEBHOOK_WINDOW 10m)"
HEARTBEAT_URL="$(env_value MONITOR_HEARTBEAT_URL)"
# Extra curl options for the health URL (e.g. --insecure for a test stack
# with a self-signed certificate). Split on spaces on purpose.
read -r -a CURL_OPTS <<< "${MONITOR_CURL_OPTS:-$(env_value MONITOR_CURL_OPTS)}"

report=()
failures=0

ok() { report+=("OK    $*"); }
fail() { report+=("FAIL  $*"); failures=$((failures + 1)); }

# 1. Public health check.
status="$(curl -sS -m 10 -o /dev/null -w '%{http_code}' "${CURL_OPTS[@]}" "$HEALTH_URL" 2>&1)"
if [ "$status" = "200" ]; then
    ok "api: $HEALTH_URL answers 200"
else
    fail "api: $HEALTH_URL answers ${status:-nothing}"
fi

# 2. Services: running, and healthy when they have a health check.
states="$(prod_compose ps --all --format '{{.Service}} {{.State}} {{.Health}}' 2>&1)"
for service in $SERVICES; do
    line="$(printf '%s\n' "$states" | awk -v s="$service" '$1 == s' | head -n 1)"
    state="$(printf '%s' "$line" | awk '{print $2}')"
    health="$(printf '%s' "$line" | awk '{print $3}')"
    if [ "$state" != "running" ]; then
        fail "service $service: ${state:-missing}"
    elif [ -n "$health" ] && [ "$health" != "healthy" ]; then
        fail "service $service: $health"
    else
        ok "service $service: running${health:+, $health}"
    fi
done

# 3. Messenger failure queue.
if failed="$(prod_sql "SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'failed'" 2>&1)"; then
    if [ "$failed" = "0" ]; then
        ok "messenger: no failed message"
    else
        fail "messenger: $failed failed message(s), see make prod-console CMD=\"messenger:failed:show\""
    fi
else
    fail "messenger: query failed ($failed)"
fi

# 4. Locker boards offline (active boards that were seen at least once).
if [ "$OFFLINE_AFTER" -gt 0 ] 2>/dev/null; then
    if offline="$(prod_sql "SELECT identifier FROM locker_device WHERE revoked_at IS NULL AND last_seen_at IS NOT NULL AND last_seen_at < UTC_TIMESTAMP() - INTERVAL ${OFFLINE_AFTER} SECOND ORDER BY identifier" 2>&1)"; then
        if [ -z "$offline" ]; then
            ok "lockers: no board offline"
        else
            fail "lockers: board(s) offline for more than ${OFFLINE_AFTER}s: $(printf '%s' "$offline" | paste -sd, -)"
        fi
    else
        fail "lockers: query failed ($offline)"
    fi
fi

# 5. Stripe webhooks refused recently (audit log lines of the app service).
refused="$(prod_compose logs --no-log-prefix --since "$WEBHOOK_WINDOW" app 2>/dev/null \
    | grep '"route":"api_stripe_webhook"' | grep -vc '"status":200' || true)"
if [ "${refused:-0}" = "0" ]; then
    ok "stripe: no webhook refused in the last $WEBHOOK_WINDOW"
else
    fail "stripe: $refused webhook(s) refused in the last $WEBHOOK_WINDOW, see make prod-logs"
fi

summary="$(printf '%s\n' "${report[@]}")"
printf '%s\n' "$summary"

if [ "$failures" -gt 0 ]; then
    ping_heartbeat "$HEARTBEAT_URL" fail "$summary"
    exit 1
fi
ping_heartbeat "$HEARTBEAT_URL" "" "$summary"
