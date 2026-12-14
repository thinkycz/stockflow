#!/usr/bin/env bash
# Existing single-host deployment. See README for the backup and Supervisor prerequisites.
set -euo pipefail
read -r -a artisan <<< "$MAKE_ARTISAN"
read -r -a composer <<< "$MAKE_COMPOSER"
ctl=${SUPERVISORCTL:-supervisorctl}
general=${GENERAL_WORKERS:-stockflow-worker:*}
assistant=${ASSISTANT_WORKERS:-stockflow-assistant:*}
gate=storage/framework/stockflow-deploying
lock=storage/framework/stockflow-deploy.lock

require_production() {
    local environment
    environment=$("${artisan[@]}" env --no-ansi)
    if [[ "$environment" != *'[production]'* ]]; then
        echo 'Refusing to deploy outside production.' >&2
        exit 1
    fi
}

# Supervisor returns 3 for a stopped group. Never treat a missing group as stopped.
worker_status() {
    local output
    output=$("$ctl" status "$1") || [[ $? == 3 ]] || return 1
    [[ -n "$output" ]] || return 1
    printf '%s\n' "$output"
}

stop_workers() {
    local target status
    for target in "$general" "$assistant"; do
        status=$(worker_status "$target")
        if grep -q ' RUNNING ' <<< "$status"; then
            "$ctl" stop "$target"
        fi
        status=$(worker_status "$target")
        awk 'NF && $2 != "STOPPED" {exit 1}' <<< "$status"
    done
}

# Check every actual process, including any positional overrides to the wrappers.
worker_timeout() {
    local status name state label pid rest args timeout=0
    status=$(worker_status "$1") || return 1
    while read -r name state label pid rest; do
        [[ "$state" == RUNNING && "$label" == pid && "$pid" =~ ^[0-9]+,$ ]] || return 1
        args=$(ps -ww -p "${pid%,}" -o args=)
        # default.sh may omit the connection, which Laravel resolves to redis.
        if [[ " $args " != *" queue:work $2 "* && ! ( "$2" == redis && " $args " == *" queue:work --"* ) ]]; then
            echo "Unexpected connection for $name" >&2
            return 1
        fi
        [[ " $args " == *" --queue=$3 "* ]] || { echo "Wrong queue for $name" >&2; return 1; }
        [[ " $args " =~ [[:space:]]--timeout=([1-9][0-9]*)[[:space:]] ]] || return 1
        if (( BASH_REMATCH[1] > timeout )); then timeout=${BASH_REMATCH[1]}; fi
    done <<< "$status"
    echo "$timeout"
}

require_production
command -v "$ctl" >/dev/null
[[ "$general" != "$assistant" && ! -e public/hot ]] || {
    echo 'Use separate worker groups and remove the Vite public/hot file before deployment.' >&2
    exit 1
}
worker_status "$general"
worker_status "$assistant"
mkdir "$lock" || { echo "Deployment locked at $lock" >&2; exit 1; }
resumed=false
cleanup() {
    local result=$?
    if (( result != 0 )); then
        echo 'Production deployment failed. Inspect the error before retrying. HTTP maintenance remains active if entered.' >&2
        if [[ "$resumed" == true ]]; then
            "${artisan[@]}" down --retry=60 || echo 'Check Laravel maintenance manually.' >&2
        fi
    fi
    rmdir "$lock"
    exit "$result"
}
trap cleanup EXIT
trap 'exit 1' INT TERM HUP

touch "$gate"
"${artisan[@]}" down --retry=60
stop_workers
"${artisan[@]}" config:clear
require_production
"${composer[@]}" install --no-dev --prefer-dist --optimize-autoloader --no-interaction
"${composer[@]}" check-platform-reqs --no-dev
npm ci --include=dev --install-links
npm run build
test -s public/build/manifest.json || { echo 'Missing Vite manifest' >&2; exit 1; }

"${artisan[@]}" stockflow:queue:diagnose --production
"${artisan[@]}" migrate:status
"${artisan[@]}" migrate --force --isolated=1 --no-interaction
pending=$("${artisan[@]}" migrate:status --pending --no-ansi)
echo "$pending"
[[ "$pending" == *"No pending migrations"* ]] || exit 1
"${artisan[@]}" stockflow:identity:diagnose
if [[ ! -e public/storage ]]; then
    "${artisan[@]}" storage:link
fi
test public/storage -ef storage/app/public
"${artisan[@]}" optimize
"${artisan[@]}" stockflow:queue:diagnose --production

"$ctl" start "$general" "$assistant"
check_workers() {
    local general_timeout assistant_timeout
    general_timeout=$(worker_timeout "$general" redis default)
    assistant_timeout=$(worker_timeout "$assistant" assistant assistant)
    "${artisan[@]}" stockflow:queue:diagnose --production \
        --worker-timeout="$general_timeout" --assistant-timeout="$assistant_timeout"
}
check_workers

# Laravel pauses scheduled jobs in maintenance. Keep HTTP gated independently.
resumed=true
"${artisan[@]}" up
"${artisan[@]}" stockflow:assistant:diagnose --wait-for-heartbeat=120
check_workers
rm "$gate"
