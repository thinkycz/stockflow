#!/usr/bin/env bash
# Exercise the real Make entry point, with no production credentials or network.
set -euo pipefail
root=$(mktemp -d)
trap 'rm -rf "$root"' EXIT
cp Makefile "$root/"
mkdir -p "$root"/{bin,storage/framework,storage/app/public,public,provision}
cp provision/production.sh "$root/provision/"
cp public/index.php "$root/public/"
cd "$root"
ln -s ../storage/app/public public/storage
export PATH="$root/bin:$PATH"
unset MAKEFLAGS MFLAGS MAKEFILES GENERAL_WORKERS ASSISTANT_WORKERS
export SUPERVISORCTL="$root/bin/supervisorctl"
cat >bin/stub <<'STUB'
#!/usr/bin/env bash
set -eu
name=$(basename "$0")
echo "$name $*" >>calls
if [[ "$name $*" == "$FAIL"* && -n "$FAIL" ]]; then exit 1; fi
case "$name $1" in
    "artisan env") echo "The application environment is [$SITE]." ;;
    "artisan migrate:status")
        if [[ "$FAIL" == pending ]]; then echo pending; else echo 'No pending migrations'; fi ;;
    "artisan down") touch down ;;
    "artisan up") rm down ;;
    "artisan stockflow:assistant:diagnose")
        test ! -f down
        test "$(php public/index.php)" = "Deployment in progress."
        ;;
    "npm run")
        if [[ "$FAIL" != manifest ]]; then
            mkdir -p public/build
            echo '{}' >public/build/manifest.json
        fi ;;
    "supervisorctl status")
        if [[ -f "stopped-$2" ]]; then echo "$2 STOPPED"; exit 3; fi
        pid=123
        if [[ "$2" == *assistant* ]]; then pid=124; fi
        echo "$2 RUNNING pid $pid, uptime 0:00:02" ;;
    "supervisorctl stop") touch "stopped-$2" ;;
    "supervisorctl start") rm -f "stopped-$2" "stopped-$3" ;;
    "ps "*)
        if [[ "$*" == *124* ]]; then
            echo 'php artisan queue:work assistant --queue=assistant --timeout=150'
        else
            echo 'php artisan queue:work --queue=default --timeout=180'
        fi ;;
esac
STUB
chmod +x bin/stub
for cmd in artisan composer npm supervisorctl ps; do ln -s stub "bin/$cmd"; done
export SITE=production FAIL=
deploy() {
    make -o .env production MAKE_ARTISAN=artisan MAKE_COMPOSER=composer >output 2>&1
}
for FAIL in 'npm run build' manifest 'artisan stockflow:queue:diagnose' 'artisan migrate --force' pending 'artisan stockflow:identity:diagnose' 'supervisorctl start' 'artisan stockflow:assistant:diagnose'; do
    rm -rf storage/framework/* public/build
    rm -f down stopped-* calls
    if deploy; then echo "Ignored failure $FAIL"; exit 1; fi
    if [[ "$FAIL" == pending ]]; then
        grep -F 'migrate:status --pending' calls
    else
        grep -F "${FAIL/manifest/npm run build}" calls
    fi
    test "$(php public/index.php)" = "Deployment in progress."
    test -f down
    case "$FAIL" in
        npm*|manifest|*queue:diagnose) if grep -F 'migrate --force' calls; then exit 1; fi ;;
    esac
done
# A corrected retry must be able to recover from failed post-start checks.
FAIL=
deploy || { cat output calls; exit 1; }
test ! -f down
test ! -e storage/framework/stockflow-deploying
if grep -E 'db:seed|cache:clear|optimize:clear|migrate:fresh|npm install' calls; then exit 1; fi
grep -F 'npm ci --include=dev' calls
grep -F 'migrate --force --isolated=1' calls
grep -F 'stockflow:assistant:diagnose --wait-for-heartbeat=' calls
mkdir storage/framework/stockflow-deploy.lock
: >calls
if deploy || grep -E 'artisan down|migrate|supervisorctl stop' calls; then exit 1; fi
rmdir storage/framework/stockflow-deploy.lock
SITE=testing
: >calls
if deploy || grep -E 'down|migrate|supervisorctl stop' calls; then exit 1; fi
echo 'Production deployment scenarios passed'
